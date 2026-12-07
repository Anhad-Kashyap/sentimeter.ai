/**
 * Measures how a student sounds while they speak, entirely in the browser.
 *
 * A Web Audio analyser samples the microphone every 50ms and keeps running
 * totals of loudness, pitch (by autocorrelation) and silences. Only those
 * summary numbers are sent with the message; the server turns them into a
 * voice tone (see app/Services/Chat/VoiceToneAnalyzer.php). The live level is
 * also reported so the recording popup can animate with the student's voice.
 */
const SAMPLE_INTERVAL_MS = 50;
const PAUSE_MIN_MS = 600;
const MIN_PITCH_HZ = 70;
const MAX_PITCH_HZ = 400;

export class VoiceToneMeter {
    constructor(stream, { onLevel = () => {} } = {}) {
        this.stream = stream;
        this.onLevel = onLevel;
        this.context = null;
        this.timer = null;
        this.reset();
    }

    reset() {
        this.startedAt = 0;
        this.frames = 0;
        this.voicedLevels = [];
        this.pitches = [];
        this.noiseFloor = null;
        this.silenceMs = 0;
        this.heardSpeech = false;
        this.pauseCount = 0;
    }

    start() {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;

        if (!AudioContextClass || !this.stream) return false;

        try {
            this.context = new AudioContextClass();
            const source = this.context.createMediaStreamSource(this.stream);
            this.analyser = this.context.createAnalyser();
            this.analyser.fftSize = 2048;
            source.connect(this.analyser);
        } catch (error) {
            this.context = null;

            return false;
        }

        this.buffer = new Float32Array(this.analyser.fftSize);
        this.reset();
        this.startedAt = performance.now();
        this.timer = setInterval(() => this.sample(), SAMPLE_INTERVAL_MS);

        return true;
    }

    sample() {
        this.analyser.getFloatTimeDomainData(this.buffer);

        let sum = 0;
        for (let i = 0; i < this.buffer.length; i++) sum += this.buffer[i] * this.buffer[i];

        const rms = Math.sqrt(sum / this.buffer.length);
        // -60 dBFS (silence) .. 0 dBFS (clipping) mapped onto 0..1.
        const level = Math.max(0, Math.min(1, (20 * Math.log10(rms || 1e-8) + 60) / 60));

        this.frames++;
        this.onLevel(level);

        // The quietest recent level is the room's background noise.
        this.noiseFloor = this.noiseFloor === null ? level : Math.min(level, this.noiseFloor * 0.995 + level * 0.005);
        const voiced = level > 0.3 && level > this.noiseFloor + 0.12;

        if (voiced) {
            if (this.heardSpeech && this.silenceMs >= PAUSE_MIN_MS) this.pauseCount++;

            this.heardSpeech = true;
            this.silenceMs = 0;
            this.voicedLevels.push(level);

            const pitch = this.detectPitch();
            if (pitch) this.pitches.push(pitch);
        } else {
            this.silenceMs += SAMPLE_INTERVAL_MS;
        }
    }

    /**
     * Autocorrelation pitch estimate over the speaking range, or null when the
     * frame is not clearly periodic (breath, consonants, background noise).
     */
    detectPitch() {
        const rate = this.context.sampleRate;
        const size = Math.min(this.buffer.length, 1024);
        const minLag = Math.floor(rate / MAX_PITCH_HZ);
        const maxLag = Math.min(Math.floor(rate / MIN_PITCH_HZ), size - 1);

        let energy = 0;
        for (let i = 0; i < size; i++) energy += this.buffer[i] * this.buffer[i];
        if (energy === 0) return null;

        let bestLag = 0;
        let bestCorrelation = 0;

        for (let lag = minLag; lag <= maxLag; lag++) {
            let correlation = 0;
            for (let i = 0; i < size - lag; i++) correlation += this.buffer[i] * this.buffer[i + lag];
            correlation /= energy;

            if (correlation > bestCorrelation) {
                bestCorrelation = correlation;
                bestLag = lag;
            }
        }

        return bestCorrelation > 0.5 && bestLag > 0 ? rate / bestLag : null;
    }

    /**
     * Stop sampling and return the summary sent with the message.
     *
     * @returns {{duration_seconds: number, speech_ratio: number, pause_count: number, loudness: number|null, loudness_variability: number, pitch_hz: number, pitch_variability: number}|null}
     */
    stop() {
        clearInterval(this.timer);
        this.timer = null;
        this.context?.close().catch(() => {});
        this.context = null;

        if (this.frames === 0) return null;

        const mean = (values) => values.reduce((total, value) => total + value, 0) / (values.length || 1);
        const deviation = (values) => {
            const average = mean(values);

            return Math.sqrt(mean(values.map((value) => (value - average) ** 2)));
        };
        const round = (value) => Math.round(value * 1000) / 1000;
        const clamp = (value) => Math.max(0, Math.min(1, value));

        const pitch = mean(this.pitches);
        const heard = this.voicedLevels.length > 0;

        return {
            duration_seconds: round((performance.now() - this.startedAt) / 1000),
            speech_ratio: round(this.voicedLevels.length / this.frames),
            pause_count: this.pauseCount,
            // Null rather than 0 when no speech was picked up, so a meter that
            // missed the voice is not mistaken for a whisper.
            loudness: heard ? round(mean(this.voicedLevels)) : null,
            // Doubled so ordinary speech sits around 0.1–0.2 and shouting
            // bursts or a breaking voice reach 0.25+.
            loudness_variability: round(clamp(deviation(this.voicedLevels) * 2)),
            pitch_hz: this.pitches.length >= 5 ? Math.round(pitch) : 0,
            pitch_variability: this.pitches.length >= 5 ? round(clamp(deviation(this.pitches) / pitch)) : 0,
        };
    }
}
