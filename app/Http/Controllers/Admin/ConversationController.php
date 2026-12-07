<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;

class ConversationController extends Controller
{
    /**
     * Delete a single chat and everything derived from it.
     *
     * Messages, analyses and reviews cascade at the database level; stored
     * voice recordings are removed from disk here.
     */
    public function destroy(Conversation $conversation): RedirectResponse
    {
        $disk = (string) config('sentimeter.student_voice.disk', 'local');

        $paths = $conversation->messages()
            ->whereNotNull('voice_audio_path')
            ->pluck('voice_audio_path')
            ->all();

        if ($paths !== []) {
            Storage::disk($disk)->delete($paths);
        }

        $conversation->delete();

        return redirect()->route('teacher.dashboard')
            ->with('status', 'Deleted the chat and its report.');
    }
}
