<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MessageAudioController extends Controller
{
    /**
     * Stream a student's microphone recording.
     *
     * The owner may listen back to their own turn; teachers and admins may
     * listen during review. Everyone else gets a 403, and missing files a 404.
     */
    public function __invoke(Request $request, Message $message): BinaryFileResponse
    {
        $user = $request->user();

        abort_unless($user !== null, 401);

        abort_unless(
            $message->conversation->isOwnedBy($user) || $user->canReviewChats(),
            403,
            'You cannot listen to this recording.'
        );

        abort_unless($message->hasVoiceAudio(), 404, 'No recording was stored for this message.');

        $disk = (string) config('centimiter.student_voice.disk', 'local');

        abort_unless(Storage::disk($disk)->exists($message->voice_audio_path), 404);

        $path = Storage::disk($disk)->path($message->voice_audio_path);

        return response()->file($path, [
            'Content-Type' => $message->voice_audio_mime ?? 'audio/webm',
            'Content-Disposition' => 'inline; filename="voice-'.$message->getKey().'"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
