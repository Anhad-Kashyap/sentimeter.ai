<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Services\Chat\MitoVoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SpeechController extends Controller
{
    /**
     * Speak text with Mito's human voice.
     *
     * The MP3 is cached server-side, so a repeated reply plays instantly. A
     * 503 is returned when the voice API is unreachable — the chat then falls
     * back to the browser's built-in speech instead of breaking.
     */
    public function __invoke(Request $request, MitoVoice $voice): BinaryFileResponse|JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'voice' => ['nullable', 'string', 'max:50'],
            'speed' => ['nullable', 'numeric', 'min:0.25', 'max:4'],
        ]);

        $path = $voice->speak(
            $validated['text'],
            $validated['voice'] ?? null,
            isset($validated['speed']) ? (float) $validated['speed'] : null,
        );

        if ($path === null) {
            return response()->json([
                'error' => 'Mito’s human voice is unavailable right now — try the browser voice instead.',
            ], 503);
        }

        return response()->file($path, [
            'Content-Type' => 'audio/mpeg',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }
}
