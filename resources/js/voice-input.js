import { VoiceToneMeter } from './voice-tone.js';

/**
 * Microphone input and spoken replies, using the browser's own speech engines.
 *
 * Two separate APIs are in play, and neither is universally available:
 *
 *  - `SpeechRecognition` (Chrome, Edge, Safari) turns speech into text. It
 *    already streams to Google's servers in Chrome, so a separate
 *    server-side transcription key is not needed for this to work.
 *  - `speechSynthesis` reads replies aloud and is present almost everywhere.
 *
 * The microphone is also captured with `MediaRecorder` while listening, and
 * the resulting audio blob is uploaded alongside the transcript so teachers
 * and admins can listen back during review. A {@link VoiceToneMeter} measures
 * loudness, pitch and pauses at the same time, so the server can estimate how
 * the student sounded. When recording is unavailable the transcript alone is
 * still sent.
 *
 * States: `idle` → `starting` (asking for the microphone) → `listening` →
 * `finishing` (waiting for the last words) → `idle`, or `error` with a notice.
 */
export class VoiceInput {
    constructor({
        button,
        transcriptTarget,
        stopButton,
        cancelButton,
        lang = 'en-GB',
        onTranscript = () => {},
        onStateChange = () => {},
        onNotice = () => {},
        onLevel = () => {},
    }) {
        this.button = button;
        this.transcriptTarget = transcriptTarget;
        this.stopButton = stopButton;
        this.cancelButton = cancelButton;
        this.lang = lang;
        this.onTranscript = onTranscript;
        this.onStateChange = onStateChange;
        this.onNotice = onNotice;
        this.onLevel = onLevel;

        this.recognition = null;
        this.state = 'idle';
        // No read-aloud toggle in the UI, so replies stay silent by default.
        this.speakReplies = false;
        this.finalTranscript = '';
        this.interimTranscript = '';
        this.lastConfidence = null;
        this.finishTimer = null;
        this.audio = null;
        this.audioUrl = null;
        this.onSpeechStart = null;
        this.onSpeechEnd = null;
        // Raw microphone capture for teacher/admin review.
        this.mediaStream = null;
        this.mediaRecorder = null;
        this.audioChunks = [];
        this.toneMeter = null;
        this.supported = this.buildRecognition();

        this.bind();
    }

    /**
     * Feature-detect the prefixed and unprefixed constructors.
     */
    buildRecognition() {
        const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;

        if (!Recognition) {
            return false;
        }

        const recognition = new Recognition();
        recognition.lang = this.lang;
        recognition.continuous = true;
        recognition.interimResults = true;
        recognition.maxAlternatives = 1;

        recognition.addEventListener('result', (event) => this.handleResult(event));
        recognition.addEventListener('error', (event) => this.handleError(event));
        recognition.addEventListener('end', () => this.handleEnd());

        this.recognition = recognition;

        return true;
    }

    bind() {
        this.button?.addEventListener('click', () => this.toggle());
        this.stopButton?.addEventListener('click', () => this.stop());
        this.cancelButton?.addEventListener('click', () => this.cancel());
    }

    toggle() {
        if (this.state === 'listening') {
            this.stop();
        } else if (this.state === 'idle' || this.state === 'error') {
            this.start();
        }
    }

    /**
     * Ask for the microphone once, then run recognition, recording and the
     * tone meter side by side on that permission.
     */
    async start() {
        if (!this.recognition) {
            this.fail('Voice input is not supported in this browser. Please use Chrome, Edge or Safari, or type your message.');
            return;
        }

        if (!window.isSecureContext) {
            this.fail('The microphone only works on a secure page (https:// or localhost). Please type your message for now.');
            return;
        }

        this.finalTranscript = '';
        this.interimTranscript = '';
        this.lastConfidence = null;
        this.renderTranscript('');
        this.setState('starting');

        const permission = await this.startRecording();

        // The student may have cancelled while the permission prompt was open.
        if (this.state !== 'starting') {
            this.cancelRecording();
            return;
        }

        if (permission === 'denied') {
            this.fail('Microphone access was blocked. Allow it in your browser settings (the lock icon in the address bar) to speak.');
            return;
        }

        if (permission === 'missing') {
            this.fail('No microphone was found. Plug one in, or type your message.');
            return;
        }

        try {
            this.recognition.start();
        } catch (error) {
            // start() throws when it is already running, which is harmless.
        }

        this.setState('listening');
    }

    /**
     * Capture raw microphone audio in parallel with speech recognition, so
     * the recording can be stored for review. Failures other than a refused
     * permission fall back to transcript-only — the chat must never break
     * because recording failed.
     *
     * @returns {Promise<'granted'|'denied'|'missing'|'unavailable'>}
     */
    async startRecording() {
        this.cancelRecording();

        if (!navigator.mediaDevices?.getUserMedia) return 'unavailable';

        try {
            this.mediaStream = await navigator.mediaDevices.getUserMedia({ audio: true });
        } catch (error) {
            this.mediaStream = null;

            if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') return 'denied';
            if (error?.name === 'NotFoundError' || error?.name === 'OverconstrainedError') return 'missing';

            return 'unavailable';
        }

        this.toneMeter = new VoiceToneMeter(this.mediaStream, { onLevel: (level) => this.onLevel(level) });
        if (!this.toneMeter.start()) this.toneMeter = null;

        if (!('MediaRecorder' in window)) return 'granted';

        try {
            const mimeType = MediaRecorder.isTypeSupported('audio/webm;codecs=opus')
                ? 'audio/webm;codecs=opus'
                : undefined;
            this.mediaRecorder = mimeType
                ? new MediaRecorder(this.mediaStream, { mimeType })
                : new MediaRecorder(this.mediaStream);
        } catch (error) {
            this.mediaRecorder = null;
            return 'granted';
        }

        this.mediaRecorder.ondataavailable = (event) => {
            if (event.data && event.data.size > 0) this.audioChunks.push(event.data);
        };

        try {
            this.mediaRecorder.start();
        } catch (error) {
            this.mediaRecorder = null;
        }

        return 'granted';
    }

    /**
     * Stop listening and send whatever was said.
     *
     * The last words are usually still "interim" when the student taps Send,
     * and only become final after `stop()`, so the transcript is read once the
     * recogniser has actually ended (with a short timeout as a safety net).
     */
    stop() {
        if (this.state !== 'listening') return;

        this.setState('finishing');
        this.finishTimer = setTimeout(() => this.completeStop(), 1500);

        try {
            this.recognition.stop();
        } catch (error) {
            this.completeStop();
        }
    }

    completeStop() {
        if (this.state !== 'finishing') return;

        clearTimeout(this.finishTimer);
        this.finishTimer = null;

        const pending = (this.finalTranscript.trim() || this.interimTranscript.trim());
        const features = this.toneMeter?.stop() ?? null;
        this.toneMeter = null;

        this.finalTranscript = '';
        this.interimTranscript = '';

        if (pending === '') {
            this.cancelRecording();
            this.fail('I did not catch any words. Try again, speaking a little closer to the microphone.');
            return;
        }

        const confidence = typeof this.lastConfidence === 'number' && this.lastConfidence > 0
            ? this.lastConfidence
            : null;

        this.lastConfidence = null;
        this.setState('idle');
        this.renderTranscript('');
        this.finishRecording((audioBlob) => this.onTranscript(pending, confidence, audioBlob, features));
    }

    /**
     * Throw away the current recording without sending anything.
     */
    cancel() {
        const wasActive = this.state === 'listening' || this.state === 'finishing' || this.state === 'starting';

        clearTimeout(this.finishTimer);
        this.finishTimer = null;
        this.setState('idle');

        if (wasActive) {
            try {
                this.recognition?.abort();
            } catch (error) {
                // Already stopped.
            }
        }

        this.finalTranscript = '';
        this.interimTranscript = '';
        this.renderTranscript('');
        this.cancelRecording();
    }

    /**
     * Stop everything and show why; the popup stays open with the message.
     */
    fail(message) {
        clearTimeout(this.finishTimer);
        this.finishTimer = null;
        this.setState('error');

        try {
            this.recognition?.abort();
        } catch (error) {
            // Already stopped.
        }

        this.cancelRecording();
        this.onNotice(message);
    }

    finishRecording(done) {
        const recorder = this.mediaRecorder;

        if (!recorder || recorder.state === 'inactive') {
            const blob = this.audioChunks.length ? new Blob(this.audioChunks, { type: recorder?.mimeType || 'audio/webm' }) : null;
            this.cancelRecording();
            done(blob);
            return;
        }

        const timeout = setTimeout(() => {
            this.cancelRecording();
            done(null);
        }, 2000);

        recorder.onstop = () => {
            clearTimeout(timeout);
            const blob = this.audioChunks.length ? new Blob(this.audioChunks, { type: recorder.mimeType || 'audio/webm' }) : null;
            const result = blob && blob.size > 0 ? blob : null;
            this.cancelRecording();
            done(result);
        };

        try {
            recorder.stop();
        } catch (error) {
            clearTimeout(timeout);
            this.cancelRecording();
            done(null);
        }
    }

    cancelRecording() {
        this.toneMeter?.stop();
        this.toneMeter = null;

        if (this.mediaRecorder) {
            this.mediaRecorder.ondataavailable = null;
            this.mediaRecorder.onstop = null;

            if (this.mediaRecorder.state !== 'inactive') {
                try {
                    this.mediaRecorder.stop();
                } catch (error) {
                    // Already stopped.
                }
            }
        }

        this.mediaRecorder = null;
        this.audioChunks = [];
        this.stopTracks();
    }

    stopTracks() {
        this.mediaStream?.getTracks().forEach((track) => track.stop());
        this.mediaStream = null;
    }

    setState(state) {
        this.state = state;
        this.onStateChange(state);

        if (this.button) {
            this.button.setAttribute('aria-pressed', String(state === 'listening'));
        }
    }

    handleEnd() {
        if (this.state === 'listening') {
            // Chrome stops on its own after a silence; restart recognition only,
            // so the recording and tone measurements carry on uninterrupted.
            try {
                this.recognition.start();
            } catch (error) {
                // Already restarting.
            }
        } else if (this.state === 'finishing') {
            this.completeStop();
        }
    }

    handleResult(event) {
        let interim = '';
        let final = '';

        // Only results from `resultIndex` on are new; earlier final ones were
        // already added, and re-adding them would repeat the student's words.
        for (let i = event.resultIndex; i < event.results.length; i++) {
            const result = event.results[i];
            const transcript = result[0].transcript;

            if (result.isFinal) {
                final += transcript;
            } else {
                interim += transcript;
            }
        }

        if (final) {
            this.finalTranscript += final;
            // Confidence is only meaningful on the newest final result, and it
            // is sent once, with the whole utterance.
            this.lastConfidence = event.results[event.results.length - 1][0]?.confidence ?? null;
        }

        this.interimTranscript = interim;
        this.renderTranscript(`${this.finalTranscript}${interim}`.trim());
    }

    handleError(event) {
        if (event.error === 'no-speech' || event.error === 'aborted') {
            return;
        }

        const messages = {
            'not-allowed': 'Microphone access was blocked. Allow it in your browser settings (the lock icon in the address bar) to speak.',
            'audio-capture': 'No microphone was found. Plug one in, or type your message.',
            'service-not-allowed': 'Speech recognition is not available in this browser. Please use Chrome, Edge or Safari, or type instead.',
            network: 'Speech recognition needs an internet connection. Please type instead.',
            'language-not-supported': 'Speech recognition does not support this language yet. Please type instead.',
        };

        this.fail(messages[event.error] ?? 'Voice input stopped unexpectedly. You can keep typing.');
    }

    renderTranscript(text) {
        if (this.transcriptTarget) {
            this.transcriptTarget.textContent = text;
            this.transcriptTarget.dataset.empty = String(text === '');
        }
    }

    setSpeakReplies(enabled) {
        this.speakReplies = enabled;

        if (!enabled) {
            this.cancelSpeech();
            this.stopHumanSpeech();
        }
    }

    /**
     * Mito's human voice: fetch rendered MP3 from the server and play it.
     * Resolves true when audio played, false when the caller should fall back
     * to the browser voice (API down, too long, rate-limited, …).
     */
    async speakHuman(text, { url, voice, speed = 1.0, csrfToken = '' } = {}) {
        if (!this.speakReplies || !url || !text) return false;

        this.stopHumanSpeech();
        this.cancelSpeech();

        let response;

        try {
            response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'audio/mpeg, application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ text: text.slice(0, 2000), voice, speed }),
            });
        } catch (error) {
            return false;
        }

        if (!response.ok) return false;

        const type = response.headers.get('content-type') ?? '';

        if (!type.includes('audio')) return false;

        const blob = await response.blob();
        this.audioUrl = URL.createObjectURL(blob);
        this.audio = new Audio(this.audioUrl);
        this.audio.onended = () => this.stopHumanSpeech();
        this.audio.onerror = () => this.stopHumanSpeech();

        this.onSpeechStart?.();

        try {
            await this.audio.play();
        } catch (error) {
            this.stopHumanSpeech();

            return false;
        }

        return true;
    }

    stopHumanSpeech() {
        if (this.audio) {
            this.audio.pause();
            this.audio = null;
        }

        if (this.audioUrl) {
            URL.revokeObjectURL(this.audioUrl);
            this.audioUrl = null;
        }

        this.onSpeechEnd?.();
    }

    /**
     * Read a reply aloud. Speech is queued so a fast exchange does not cut the
     * student off halfway through a sentence.
     */
    speak(text) {
        if (!this.speakReplies || !('speechSynthesis' in window)) return;

        const utterance = new SpeechSynthesisUtterance(text);
        utterance.lang = this.lang;
        utterance.rate = 0.98;
        utterance.pitch = 1;

        window.speechSynthesis.speak(utterance);
    }

    cancelSpeech() {
        if ('speechSynthesis' in window) {
            window.speechSynthesis.cancel();
        }
    }
}