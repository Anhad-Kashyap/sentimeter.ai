import { VoiceInput } from './voice-input.js';
import { ConversationReporter } from './conversation-reporter.js';

/**
 * The chat screen: sending turns, speaking turns, and telling the server when
 * the conversation is over.
 *
 * Kept as plain DOM code rather than a framework because the whole interface is
 * one form plus a message list, and the interesting parts are the browser
 * Speech API integration and the reliable unload reporting, neither of which a
 * component library helps with.
 */
class ChatScreen {
    constructor(root) {
        this.root = root;
        this.form = root.querySelector('[data-chat-form]');
        this.input = root.querySelector('[data-chat-input]');
        this.submitButton = root.querySelector('[data-chat-submit]');
        // The scroll region carries both attributes (see show.blade.php). Accept
        // either so an old cached view still works after deploy.
        this.stream = root.querySelector('[data-chat-stream]') ?? root.querySelector('[data-chat-scroll]');
        this.typing = root.querySelector('[data-typing]');
        this.typingLabel = root.querySelector('[data-typing-label]');
        this.status = root.querySelector('[data-chat-status]');
        this.transcript = root.querySelector('[data-voice-transcript]');
        this.engineSelect = root.querySelector('[data-voice-engine]');
        this.mitoVoiceSelect = root.querySelector('[data-mito-voice]');
        this.mitoVoiceWrap = root.querySelector('[data-mito-voice-wrap]');
        this.speechUrl = root.dataset.speechUrl ?? '';
        this.mitoAvatar = root.dataset.mitoAvatar ?? '';
        this.readOnly = root.dataset.readOnly === 'true';
        this.idleSeconds = Number(root.dataset.idleSeconds || 60);
        this.csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

        this.isSending = false;
        this.pendingStudent = null;
        this.voiceEngine = localStorage.getItem('mito-voice-engine') || 'human';
        this.mitoVoice = localStorage.getItem('mito-voice-id') || this.mitoVoiceSelect?.value || 'british-female';

        // The recording popup (see show.blade.php).
        this.voiceDialog = root.querySelector('[data-voice-dialog]');
        this.voiceDialogStatus = root.querySelector('[data-voice-dialog-status]');
        this.voiceLevel = root.querySelector('[data-voice-level]');
        this.voiceTimer = root.querySelector('[data-voice-timer]');
        this.voiceError = root.querySelector('[data-voice-error]');
        this.voiceSendButton = root.querySelector('[data-voice-stop]');
        this.voiceRetryButton = root.querySelector('[data-voice-retry]');
        this.voiceTimerHandle = null;
        this.voiceStartedAt = 0;

        this.endButton = document.querySelector('[data-end-chat]');
        this.liveMood = document.querySelector('[data-live-mood]');

        this.voice = new VoiceInput({
            button: root.querySelector('[data-voice-toggle]'),
            transcriptTarget: this.transcript,
            stopButton: this.voiceSendButton,
            cancelButton: root.querySelector('[data-voice-cancel]'),
            lang: root.dataset.voiceLang || document.documentElement.lang || 'en-GB',
            onTranscript: (text, confidence, audioBlob, features) => this.handleTranscript(text, confidence, audioBlob, features),
            onStateChange: (state) => this.handleVoiceState(state),
            onNotice: (message) => this.showVoiceError(message),
            onLevel: (level) => this.renderVoiceLevel(level),
        });

        this.reporter = new ConversationReporter({
            idleSeconds: this.idleSeconds,
            endUrl: root.dataset.endUrl,
            closeUrl: root.dataset.closeUrl,
            isBusy: () => this.isSending || this.voice.state !== 'idle',
            onReporting: () => this.showEnding(),
            onReported: (data) => this.showEnded(data),
            onFailed: () => this.showEndFailed(),
        });

        this.bind();
    }

    bind() {
        this.form?.addEventListener('submit', (event) => this.handleSubmit(event));

        this.input?.addEventListener('keydown', (event) => {
            // Enter sends, Shift+Enter makes a new line. On a phone keyboard the
            // key event does not fire, so the form submit handler covers that.
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                this.form.requestSubmit();
            }
        });

        this.input?.addEventListener('input', () => this.autoGrow());

        this.root.querySelectorAll('[data-chat-starter]').forEach((starter) => {
            starter.addEventListener('click', () => {
                if (!this.input || this.readOnly) return;

                this.input.value = starter.textContent.trim();
                this.autoGrow();
                this.form?.requestSubmit();
            });
        });

        this.endButton?.addEventListener('click', (event) => {
            event.preventDefault();

            if (this.isSending) return;

            this.voice.cancel();

            // Nothing was said, so there is nothing to analyse or email.
            if (!this.reporter.hasExchangedMessages) {
                window.location.href = this.root.dataset.indexUrl || '/';
                return;
            }

            this.reporter.report('manual');
        });

        this.voiceRetryButton?.addEventListener('click', () => this.voice.start());

        // Escape closes the popup natively; treat that as Cancel so the
        // microphone is released too.
        this.voiceDialog?.addEventListener('cancel', () => this.voice.cancel());

        this.root.querySelector('[data-voice-read-aloud]')?.addEventListener('change', (event) => {
            this.voice.setSpeakReplies(event.target.checked);
        });

        if (this.engineSelect) {
            this.engineSelect.value = this.voiceEngine;
            this.engineSelect.addEventListener('change', (event) => {
                this.voiceEngine = event.target.value;
                localStorage.setItem('mito-voice-engine', this.voiceEngine);
                this.syncVoiceUi();
            });
        }

        if (this.mitoVoiceSelect) {
            this.mitoVoiceSelect.value = this.mitoVoice;
            this.mitoVoiceSelect.addEventListener('change', (event) => {
                this.mitoVoice = event.target.value;
                localStorage.setItem('mito-voice-id', this.mitoVoice);
            });
        }

        this.voice.onSpeechStart = () => { this.root.dataset.mitoSpeaking = 'true'; };
        this.voice.onSpeechEnd = () => { this.root.dataset.mitoSpeaking = 'false'; };

        this.syncVoiceUi();
        this.hideTyping();
        this.scrollToLatest();
    }

    syncVoiceUi() {
        if (this.mitoVoiceWrap) {
            this.mitoVoiceWrap.style.display = this.voiceEngine === 'human' ? '' : 'none';
        }
    }

    /**
     * Read a reply aloud with the chosen voice: Mito's human voice first,
     * falling back to the browser voice when the API is unreachable.
     */
    async speakReply(text) {
        if (this.voiceEngine === 'human' && this.speechUrl) {
            const played = await this.voice.speakHuman(text, {
                url: this.speechUrl,
                voice: this.mitoVoice,
                csrfToken: this.csrfToken,
            });

            if (played) return;
        }

        this.voice.speak(text);
    }

    autoGrow() {
        if (!this.input) return;

        this.input.style.height = 'auto';
        this.input.style.height = `${Math.min(this.input.scrollHeight, 160)}px`;
    }

    handleSubmit(event) {
        event.preventDefault();

        if (this.readOnly) return;

        const content = this.input.value.trim();

        if (content === '') return;

        if (this.isSending) {
            this.setStatus('Mito is still replying — your message is saved, send it in a moment.', 'notice');
            return;
        }

        this.send({ content, isVoice: false });
    }

    /**
     * A finished voice turn is sent the same way a typed one is, plus the raw
     * microphone recording when the browser could capture one.
     */
    handleTranscript(text, confidence, audioBlob = null, features = null) {
        if (this.readOnly || this.isSending) return;

        this.send({
            content: text,
            isVoice: true,
            confidence,
            locale: this.voice.lang,
            features,
        }, audioBlob);
    }

    /**
     * The popup follows the recogniser: it opens as soon as the microphone is
     * requested, stays open with a message when something goes wrong, and
     * closes once the words have been handed over (or the student cancels).
     */
    handleVoiceState(state) {
        this.root.dataset.voiceRecording = String(state === 'listening');

        if (this.voiceDialog) {
            this.voiceDialog.dataset.voiceState = state;
        }

        const labels = {
            starting: 'Getting the microphone ready… allow access if your browser asks.',
            listening: 'Listening… tap Send when you are done.',
            finishing: 'Catching your last words…',
            error: 'The microphone could not be used.',
        };

        if (state === 'idle') {
            this.stopVoiceTimer();
            this.renderVoiceLevel(0);

            if (this.voiceDialog?.open) this.voiceDialog.close();

            return;
        }

        if (this.voiceDialog && !this.voiceDialog.open) {
            this.voiceDialog.showModal();
        }

        if (this.voiceDialogStatus) this.voiceDialogStatus.textContent = labels[state] ?? '';
        if (this.voiceSendButton) {
            this.voiceSendButton.hidden = state === 'error';
            this.voiceSendButton.disabled = state !== 'listening';
        }
        if (this.voiceRetryButton) this.voiceRetryButton.hidden = state !== 'error';
        if (this.voiceError && state !== 'error') this.voiceError.hidden = true;

        if (state === 'listening') {
            this.startVoiceTimer();
        } else if (state === 'error') {
            this.stopVoiceTimer();
            this.renderVoiceLevel(0);
        }
    }

    showVoiceError(message) {
        if (this.voiceError) {
            this.voiceError.textContent = message;
            this.voiceError.hidden = false;
        } else {
            this.setStatus(message, 'notice');
        }
    }

    renderVoiceLevel(level) {
        if (this.voiceLevel) {
            this.voiceLevel.style.transform = `scale(${1 + Math.min(level, 1) * 0.6})`;
        }
    }

    startVoiceTimer() {
        this.stopVoiceTimer();
        this.voiceStartedAt = Date.now();

        const tick = () => {
            const seconds = Math.floor((Date.now() - this.voiceStartedAt) / 1000);

            if (this.voiceTimer) {
                this.voiceTimer.textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
            }
        };

        tick();
        this.voiceTimerHandle = setInterval(tick, 500);
    }

    stopVoiceTimer() {
        clearInterval(this.voiceTimerHandle);
        this.voiceTimerHandle = null;
    }

    async send(payload, audioBlob = null) {
        this.setSending(true);
        this.voice.stopHumanSpeech();
        this.showTyping('Mito is thinking…');
        this.reporter.markActive();

        // Optimistic student bubble so the chat feels instant. It is kept when
        // the server replies; only the assistant bubble is appended on success.
        this.pendingStudent = this.appendMessage(
            { content: payload.content, is_voice: payload.isVoice ?? false, voice_confidence: payload.confidence ?? null },
            'student',
        );
        if (!payload.isVoice) {
            this.input.value = '';
            this.autoGrow();
        }

        try {
            const isVoice = payload.isVoice ?? false;
            const hasAudio = audioBlob instanceof Blob && audioBlob.size > 0 && isVoice;
            let body;
            let headers = {
                Accept: 'application/json',
                'X-CSRF-TOKEN': this.csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            };

            if (hasAudio) {
                const form = new FormData();
                form.append('content', payload.content);
                form.append('is_voice', '1');
                if (payload.confidence != null) form.append('voice_confidence', String(payload.confidence));
                if (payload.locale) form.append('voice_locale', String(payload.locale));
                if (payload.features) form.append('voice_features', JSON.stringify(payload.features));
                form.append('voice_audio', audioBlob, 'voice.webm');
                body = form;
            } else {
                // Same field names as the multipart branch, so a spoken turn
                // without a recording is still stored as spoken.
                headers['Content-Type'] = 'application/json';
                body = JSON.stringify({
                    content: payload.content,
                    is_voice: isVoice,
                    ...(isVoice ? {
                        voice_confidence: payload.confidence ?? null,
                        voice_locale: payload.locale ?? null,
                        voice_features: payload.features ?? null,
                    } : {}),
                });
            }

            const response = await fetch(this.form.action, {
                method: 'POST',
                headers,
                body,
            });

            if (response.status === 403) {
                // The chat was ended elsewhere (another tab, or the idle timer).
                this.lockComposer('This chat has ended. Start a new chat to keep talking.');
                return;
            }

            if (!response.ok) {
                throw new Error(`Request failed with status ${response.status}`);
            }

            const data = await response.json();

            this.render(data);

            this.setStatus(this.statusForReply(data), 'success');
            this.reporter.resetIdleTimer();
        } catch (error) {
            // Give the words back so nothing the student wrote is lost.
            if (!payload.isVoice && this.input && this.input.value.trim() === '') {
                this.input.value = payload.content;
                this.autoGrow();
            }

            this.setStatus('Something went wrong sending that. Please try again.', 'error');
        } finally {
            this.hideTyping();
            this.setSending(false);
            this.pendingStudent = null;
        }
    }

    render(data) {
        // The student bubble is already on screen (optimistic), so only add it
        // if the optimistic append did not happen (e.g. voice flow).
        if (!this.pendingStudent) {
            this.appendMessage(data.student_message, 'student');
        } else if (data.student_message?.voice_audio_url) {
            this.attachAudio(this.pendingStudent, data.student_message.voice_audio_url);
        }

        this.hideTyping();
        this.typeAssistantMessage(data.assistant_message);

        this.renderLiveMood(data.emotion);

        if (data.assistant_message?.content) {
            this.speakReply(data.assistant_message.content);
        }

        if (data.degraded) {
            this.setStatus('Mito is having trouble connecting, so that reply is a safe placeholder. ✦', 'notice');
        }
    }

    /**
     * The "Mito senses" chip in the header follows every reply.
     */
    renderLiveMood(emotion) {
        if (!emotion) return;

        const text = `${emotion.emoji ?? ''} ${emotion.label ?? ''}`.trim();

        document.querySelectorAll('[data-live-emotion]').forEach((badge) => {
            badge.textContent = text;
        });

        if (this.liveMood) {
            const value = this.liveMood.querySelector('[data-live-mood-value]');
            if (value) value.textContent = text;
            this.liveMood.hidden = false;
        }
    }

    showEnding() {
        this.lockComposer('');
        this.endButton?.setAttribute('disabled', '');
        this.showTyping('Ending the chat…');
    }

    /**
     * Show the finished report in the chat, so the student sees straight away
     * that the chat is over and who was told.
     */
    showEnded(data) {
        this.hideTyping();
        this.endButton?.remove();

        if (data?.audience !== 'staff') {
            this.showStudentGoodbye();
            return;
        }

        const analysis = data?.analysis;
        const card = document.createElement('div');
        card.className = 'mito-msg mx-auto max-w-md rounded-2xl bg-white/95 p-4 text-center text-sm text-slate-700 shadow-md ring-1 ring-indigo-100';

        const title = document.createElement('p');
        title.className = 'font-semibold text-slate-900';
        title.textContent = 'This chat has ended ✦';
        card.appendChild(title);

        if (analysis) {
            const mood = document.createElement('p');
            mood.className = 'mt-2 text-indigo-700';
            mood.textContent = `${analysis.emotion?.emoji ?? ''} Overall you seemed: ${analysis.emotion?.label ?? ''}`;
            card.appendChild(mood);

            if (analysis.summary) {
                const summary = document.createElement('p');
                summary.className = 'mt-2 text-xs leading-relaxed text-slate-500';
                summary.textContent = analysis.summary;
                card.appendChild(summary);
            }

            this.renderLiveMood(analysis.emotion);
        }

        const sent = document.createElement('p');
        sent.className = 'mt-3 text-xs font-medium text-emerald-700';
        sent.textContent = analysis?.emailed && analysis.emailed_to?.length
            ? `Report emailed to ${analysis.emailed_to.join(', ')}.`
            : 'Your report is being prepared and will be emailed shortly.';
        card.appendChild(sent);

        this.stream?.appendChild(card);
        this.scrollToLatest();
        this.lockComposer('Chat ended. Start a new chat from the chats list to talk again.');
        this.setStatus('Chat ended and reported.', 'success');
    }

    /**
     * Students are never shown the analysis of their chat — it goes privately
     * to their parent or school contact — so they get reassurance only.
     */
    showStudentGoodbye() {
        const card = document.createElement('div');
        card.className = 'mito-msg mx-auto max-w-md rounded-2xl bg-gradient-to-br from-indigo-50 via-white to-fuchsia-50 p-5 text-center shadow-md ring-1 ring-indigo-100';

        if (this.mitoAvatar) {
            const avatar = document.createElement('img');
            avatar.src = this.mitoAvatar;
            avatar.alt = '';
            avatar.className = 'mito-avatar mx-auto h-14 w-14 rounded-full bg-white object-cover shadow-md ring-2 ring-indigo-100';
            card.appendChild(avatar);
        }

        const title = document.createElement('p');
        title.className = 'mt-3 text-base font-semibold text-slate-900';
        title.textContent = 'You are safe. We are with you. 💜';
        card.appendChild(title);

        const body = document.createElement('p');
        body.className = 'mt-2 text-sm leading-relaxed text-slate-600';
        body.textContent = "Don't worry — you are not alone. Thank you for talking to me today. "
            + 'Whenever you need to talk again, I am right here. ✦';
        card.appendChild(body);

        const help = document.createElement('p');
        help.className = 'mt-3 text-xs leading-relaxed text-slate-500';
        const supportLine = this.root.dataset.supportLine;
        help.textContent = 'If anything ever feels like too much, talk to a trusted adult'
            + (supportLine ? `, or call ${supportLine}` : '') + '.';
        card.appendChild(help);

        this.stream?.appendChild(card);
        this.scrollToLatest();
        this.lockComposer('');
        this.setStatus('Chat ended. Start a new chat from your chats list any time.', 'notice');
    }

    showEndFailed() {
        this.hideTyping();
        this.endButton?.removeAttribute('disabled');
        this.unlockComposer();
        this.setStatus('Could not end the chat. Check your connection and try again.', 'error');
    }

    lockComposer(message) {
        this.readOnly = true;
        this.form?.querySelectorAll('textarea, button').forEach((field) => { field.disabled = true; });
        if (message) this.setStatus(message, 'notice');
    }

    unlockComposer() {
        this.readOnly = false;
        this.form?.querySelectorAll('textarea, button').forEach((field) => { field.disabled = false; });
    }

    statusForReply(data) {
        if (data.needs_crisis_support) {
            return 'Please talk to a trusted adult today. You should not have to handle this alone.';
        }

        if (data.risk_score >= 60) {
            return 'What you described sounds serious. Please tell a teacher you trust.';
        }

        return 'Reply sent. ✦';
    }

    /**
     * Mito's reply types out live so the conversation feels human, then settles
     * into the final text (reduced-motion users get it instantly).
     */
    typeAssistantMessage(message) {
        const node = this.appendMessage({ content: '', is_voice: false }, 'assistant', true);
        const body = node?.querySelector('[data-msg-body]');

        if (!body || !message?.content) {
            if (body && message?.content) body.textContent = message.content;
            this.scrollToLatest();
            return;
        }

        const full = message.content;
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (reduceMotion || full.length < 12) {
            body.textContent = full;
            this.finishAssistantBubble(node, message);
            return;
        }

        let i = 0;
        body.textContent = '✦ ';

        const step = () => {
            i += 2;
            body.textContent = full.slice(0, i);
            this.scrollToLatest(false);

            if (i < full.length) {
                requestAnimationFrame(() => setTimeout(step, 18));
            } else {
                this.finishAssistantBubble(node, message);
            }
        };

        requestAnimationFrame(() => setTimeout(step, 120));
    }

    finishAssistantBubble(node, message) {
        if (message?.is_voice) {
            const meta = document.createElement('p');
            meta.className = 'mt-1.5 text-[11px] font-medium text-slate-400';
            meta.textContent = 'Spoken'
                + (message.voice_confidence ? ` · ${Math.round(message.voice_confidence * 100)}% clear` : '');
            node.querySelector('div')?.appendChild(meta);
        }

        this.scrollToLatest();
    }

    appendMessage(message, role, returnNode = false) {
        if (!this.stream || !message) return null;

        // The empty-state placeholder must go once the first bubble lands.
        const emptyState = this.stream.querySelector('[data-chat-empty]');
        if (emptyState && emptyState.parentElement === this.stream) {
            emptyState.remove();
        }

        const isStudent = role === 'student';
        const wrapper = document.createElement('div');
        wrapper.className = `mito-msg flex items-end gap-2 ${isStudent ? 'justify-end' : 'justify-start'}`;

        if (!isStudent) {
            const avatar = document.createElement('img');
            avatar.src = this.mitoAvatar;
            avatar.alt = 'Mito, your wellbeing companion';
            avatar.className = 'mito-avatar mb-0.5 h-7 w-7 shrink-0 rounded-full bg-white object-cover shadow-sm ring-1 ring-indigo-100';
            wrapper.appendChild(avatar);
        }

        const bubble = document.createElement('div');
        bubble.className = isStudent
            ? 'max-w-[85%] rounded-2xl rounded-br-md bg-gradient-to-br from-indigo-600 to-violet-600 px-4 py-2.5 text-sm text-white shadow-md shadow-indigo-600/25 sm:max-w-[75%]'
            : 'max-w-[85%] sm:max-w-[75%] rounded-2xl rounded-bl-md bg-white/95 px-4 py-2.5 text-sm text-slate-800 shadow-md shadow-slate-400/10 ring-1 ring-white backdrop-blur';

        if (!isStudent) {
            const name = document.createElement('p');
            name.className = 'mb-1 text-[11px] font-semibold tracking-wide text-indigo-500';
            name.textContent = 'Mito ✦';
            bubble.appendChild(name);
        }

        const body = document.createElement('p');
        body.className = 'whitespace-pre-wrap break-words leading-relaxed';
        body.setAttribute('data-msg-body', '');
        body.textContent = message.content ?? '';
        bubble.appendChild(body);

        if (message.voice_audio_url) {
            bubble.appendChild(this.buildAudioPlayer(message.voice_audio_url));
        }

        const sentAt = message.created_at ? new Date(message.created_at) : new Date();
        const meta = document.createElement('p');
        meta.className = `mt-1 text-right text-[10px] font-medium ${isStudent ? 'text-indigo-200' : 'text-slate-400'}`;
        meta.setAttribute('data-msg-meta', '');
        meta.textContent = (message.is_voice && isStudent
            ? `🎤 Spoken${message.voice_confidence ? ` · ${Math.round(message.voice_confidence * 100)}% clear` : ''} · `
            : '') + sentAt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: false });
        bubble.appendChild(meta);

        wrapper.appendChild(bubble);

        // Ordering rule: a student message goes right before the live thinking
        // bubble; Mito's reply always goes last. Never anchor to a stale hidden
        // node — that once stacked a reply above the student's own message.
        if (isStudent && this.thinkingBubble?.parentElement === this.stream) {
            this.stream.insertBefore(wrapper, this.thinkingBubble);
        } else {
            this.stream.appendChild(wrapper);
        }

        this.scrollToLatest();

        if (returnNode) return wrapper;
        return wrapper;
    }

    attachAudio(node, url) {
        if (!node || !url || node.querySelector('audio')) return;

        const bubble = node.querySelector('div');
        if (!bubble) return;

        bubble.insertBefore(this.buildAudioPlayer(url), bubble.querySelector('[data-msg-meta]'));
    }

    buildAudioPlayer(url) {
        const player = document.createElement('audio');
        player.controls = true;
        player.preload = 'none';
        player.src = url;
        player.className = 'mt-2 h-9 w-full max-w-xs';

        return player;
    }

    showTyping(text = 'Mito is thinking…') {
        // Like WhatsApp, typing lives inside the chat stream — the composer
        // status stays empty until the reply lands (or an error happens).
        // The bubble is built fresh on every send and pinned last, so no
        // stale or missing node can ever swallow it silently.
        this.hideTyping();

        this.thinkingBubble = this.buildThinkingBubble();
        this.stream?.appendChild(this.thinkingBubble);

        if (this.status) {
            this.status.textContent = '';
        }

        this.root.dataset.mitoThinking = 'true';
        this.setThinkingText(text);
        this.startThinkingCycle();
        this.scrollToLatest();
    }

    hideTyping() {
        this.stopThinkingCycle();
        this.root.dataset.mitoThinking = 'false';

        this.thinkingBubble?.remove();
        this.thinkingBubble = null;

        if (this.typing) {
            this.typing.style.display = 'none';
        }
    }

    /**
     * A brand-new typing bubble, independent of whatever the server rendered,
     * so a cached page can never leave Mito thinking invisibly.
     */
    buildThinkingBubble() {
        const node = document.createElement('div');
        node.className = 'mito-msg flex items-end justify-start gap-2';

        if (this.mitoAvatar) {
            const avatar = document.createElement('img');
            avatar.src = this.mitoAvatar;
            avatar.alt = 'Mito is thinking';
            avatar.className = 'mito-avatar mb-0.5 h-7 w-7 shrink-0 rounded-full bg-white object-cover shadow-sm ring-1 ring-indigo-100';
            node.appendChild(avatar);
        } else {
            const fallback = document.createElement('span');
            fallback.className = 'mito-avatar mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 to-fuchsia-500 text-xs font-bold text-white shadow-sm';
            fallback.textContent = '✦';
            node.appendChild(fallback);
        }

        const bubble = document.createElement('div');
        bubble.className = 'flex items-center gap-1.5 rounded-2xl rounded-bl-md bg-white/95 px-4 py-3 shadow-md shadow-slate-400/10 ring-1 ring-white backdrop-blur';

        this.thinkingLabel = document.createElement('span');
        this.thinkingLabel.className = 'text-xs font-medium text-slate-500';
        this.thinkingLabel.textContent = 'Mito is thinking';
        bubble.appendChild(this.thinkingLabel);

        const dots = document.createElement('span');
        dots.className = 'mito-dots flex gap-1';
        dots.innerHTML = '<i></i><i></i><i></i>';
        bubble.appendChild(dots);

        node.appendChild(bubble);

        return node;
    }

    /**
     * While Mito takes its 7–8 seconds, rotate lively lines on the typing
     * bubble inside the chat, so the wait feels like a real person thinking
     * and typing. The composer status stays empty until the reply lands.
     */
    startThinkingCycle() {
        this.stopThinkingCycle();

        const phrases = ['Mito is thinking…', 'Mito is typing…', 'Almost there… ✦'];
        let i = 0;

        this.thinkingTimer = setInterval(() => {
            i = (i + 1) % phrases.length;
            this.setThinkingText(phrases[i]);
        }, 2200);
    }

    setThinkingText(text) {
        const clean = text.replace(/…$/, '').replace(/ ✦$/, '');

        if (this.thinkingLabel) {
            this.thinkingLabel.textContent = clean;
        }

        if (this.typingLabel) {
            this.typingLabel.textContent = clean;
        }
    }

    stopThinkingCycle() {
        if (this.thinkingTimer) {
            clearInterval(this.thinkingTimer);
            this.thinkingTimer = null;
        }
    }

    scrollToLatest(animate = true) {
        if (!this.stream) return;

        const run = () => {
            this.stream.scrollTop = this.stream.scrollHeight;
        };

        if (animate) requestAnimationFrame(run);
        else run();
    }

    setSending(sending) {
        this.isSending = sending;

        if (this.submitButton) {
            this.submitButton.disabled = sending || this.readOnly;
            this.submitButton.setAttribute('aria-busy', String(sending));
            this.submitButton.querySelector('[data-send-icon]')?.classList.toggle('hidden', sending);
            this.submitButton.querySelector('[data-send-spinner]')?.classList.toggle('hidden', !sending);
        }

        const voiceToggle = this.root.querySelector('[data-voice-toggle]');
        if (voiceToggle) voiceToggle.disabled = sending || this.readOnly;

        if (this.input) {
            this.input.disabled = this.readOnly;
            this.input.placeholder = sending
                ? 'Mito is replying… you can keep typing'
                : 'Message Mito…';

            if (!sending && !this.readOnly && !this.isTouchDevice()) this.input.focus();
        }
    }

    /**
     * Refocusing the box on a phone pops the keyboard over the reply the
     * student is about to read, so focus only moves on desktop.
     */
    isTouchDevice() {
        return window.matchMedia('(pointer: coarse)').matches;
    }

    setStatus(message, kind) {
        if (!this.status) return;

        this.status.textContent = message;
        this.status.dataset.kind = kind;
        this.status.classList.toggle('text-rose-600', kind === 'error');
        this.status.classList.toggle('text-emerald-600', kind === 'success');
        this.status.classList.toggle('text-slate-400', kind !== 'error' && kind !== 'success');
    }
}

const root = document.querySelector('[data-chat-screen]');

if (root) {
    new ChatScreen(root);
}

export { ChatScreen };
