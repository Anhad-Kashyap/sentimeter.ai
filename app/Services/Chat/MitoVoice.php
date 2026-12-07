<?php

namespace App\Services\Chat;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Mito's human speaking voice, via xkiro's text-to-speech API.
 *
 * Speech is billed per character and holds an upstream connection while it
 * renders, so generated audio is cached on disk keyed by the exact text, voice
 * and speed — a repeated reply costs nothing and plays instantly.
 *
 * Returns null (never throws) when the voice is unavailable, so callers can
 * fall back to the browser's built-in speech without breaking the chat.
 */
class MitoVoice
{
    public function __construct(private readonly HttpFactory $http) {}

    public function isAvailable(): bool
    {
        return (bool) config('centimiter.voice.enabled')
            && filled(config('centimiter.gateway.api_key'));
    }

    /**
     * Render text to speech and return the absolute path of the cached MP3,
     * or null when the human voice cannot be reached.
     */
    public function speak(string $text, ?string $voice = null, ?float $speed = null): ?string
    {
        $text = trim($text);

        if ($text === '' || ! $this->isAvailable()) {
            return null;
        }

        $voice = $this->resolveVoice($voice);
        $speed = $this->resolveSpeed($speed);
        $config = config('centimiter.voice');

        $text = mb_substr($text, 0, (int) $config['max_chars']);

        $path = 'voices/'.sha1(implode('|', [
            $text,
            $voice,
            (string) $speed,
            (string) $config['model'],
            (string) $config['format'],
        ])).'.'.$config['format'];

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->path($path);
        }

        $gateway = config('centimiter.gateway');

        try {
            $response = $this->http
                ->baseUrl($gateway['base_url'])
                ->withToken((string) $gateway['api_key'])
                ->accept('*/*')
                ->asJson()
                ->connectTimeout($gateway['connect_timeout'])
                ->timeout((int) $config['timeout'])
                ->post('/audio/speech', [
                    'model' => $config['model'],
                    'input' => $text,
                    'voice' => $voice,
                    'response_format' => $config['format'],
                    'speed' => $speed,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Mito voice unreachable, falling back to browser speech.', [
                'reason' => $exception->getMessage(),
            ]);

            return null;
        }

        if ($response->failed() || $response->body() === '') {
            Log::warning('Mito voice request failed, falling back to browser speech.', [
                'status' => $response->status(),
            ]);

            return null;
        }

        Storage::disk('local')->put($path, $response->body());

        return Storage::disk('local')->path($path);
    }

    private function resolveVoice(?string $voice): string
    {
        $voices = config('centimiter.voice.voices', []);
        $default = (string) config('centimiter.voice.default');

        return array_key_exists($voice, $voices) ? (string) $voice : $default;
    }

    private function resolveSpeed(?float $speed): float
    {
        if ($speed === null) {
            return (float) config('centimiter.voice.speed', 1.0);
        }

        return min(4.0, max(0.25, $speed));
    }
}
