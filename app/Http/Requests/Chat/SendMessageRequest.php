<?php

namespace App\Http\Requests\Chat;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SendMessageRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    private const VOICE_FEATURE_KEYS = [
        'duration_seconds',
        'speech_ratio',
        'pause_count',
        'loudness',
        'loudness_variability',
        'pitch_hz',
        'pitch_variability',
    ];

    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation !== null
            && $this->user()?->can('update', $conversation) === true;
    }

    /**
     * A multipart upload (audio attached) can only carry the voice
     * measurements as a JSON string, so it is decoded before validation.
     */
    protected function prepareForValidation(): void
    {
        $features = $this->input('voice_features');

        if (is_string($features)) {
            $decoded = json_decode($features, true);

            $this->merge(['voice_features' => is_array($decoded) ? $decoded : null]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'content' => [
                'required',
                'string',
                'min:1',
                'max:'.config('sentimeter.chat.max_voice_input_length'),
            ],
            // Set by the browser when the message was spoken rather than typed.
            'is_voice' => ['sometimes', 'boolean'],
            'voice_confidence' => ['nullable', 'numeric', 'between:0,1'],
            'voice_locale' => ['nullable', 'string', 'max:20'],
            // Raw microphone recording, captured alongside the transcript so
            // teachers/admins can listen back. Optional: transcript-only turns
            // from browsers without MediaRecorder still pass.
            // How the student sounded, measured in the browser while speaking.
            'voice_features' => ['nullable', 'array'],
            'voice_features.duration_seconds' => ['nullable', 'numeric', 'between:0,3600'],
            'voice_features.speech_ratio' => ['nullable', 'numeric', 'between:0,1'],
            'voice_features.pause_count' => ['nullable', 'integer', 'between:0,10000'],
            'voice_features.loudness' => ['nullable', 'numeric', 'between:0,1'],
            'voice_features.loudness_variability' => ['nullable', 'numeric', 'between:0,1'],
            'voice_features.pitch_hz' => ['nullable', 'numeric', 'between:0,2000'],
            'voice_features.pitch_variability' => ['nullable', 'numeric', 'between:0,1'],
            'voice_audio' => ['nullable', 'file', 'max:'.config('sentimeter.student_voice.max_size_kb'), 'mimetypes:audio/webm,audio/mp4,audio/mpeg,audio/ogg,audio/wav,audio/x-wav,audio/mp3,audio/aac,audio/m4a'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content.required' => 'Say something, or tap the microphone to speak.',
        ];
    }

    /**
     * Typed messages have their own, shorter limit. Speech recognition returns
     * long unedited sentences, so the ceiling only applies to what was typed.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->boolean('is_voice')) {
                    return;
                }

                $max = (int) config('sentimeter.chat.max_input_length');

                if (mb_strlen(trim((string) $this->input('content'))) > $max) {
                    $validator->errors()->add('content', "Please keep messages under {$max} characters.");
                }
            },
        ];
    }

    /**
     * The student's message, trimmed.
     */
    public function messageContent(): string
    {
        return trim((string) $this->string('content'));
    }

    /**
     * Only the validated measurement keys, so nothing unexpected is stored.
     *
     * @return array<string, float|int>
     */
    public function voiceFeatures(): array
    {
        $features = array_intersect_key(
            $this->validated('voice_features') ?? [],
            array_flip(self::VOICE_FEATURE_KEYS),
        );

        return array_map(
            static fn (mixed $value): float => (float) $value,
            array_filter($features, static fn (mixed $value): bool => is_numeric($value)),
        );
    }

    public function isVoiceTurn(): bool
    {
        return $this->boolean('is_voice');
    }
}
