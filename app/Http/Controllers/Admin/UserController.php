<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class UserController extends Controller
{
    /**
     * Delete a student or teacher and all of their content.
     *
     * Conversations, messages, analyses and reviews cascade at the database
     * level; stored voice recordings are removed from disk here.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, 'You cannot delete your own account.');
        abort_if($user->isAdmin(), 422, 'Admin accounts cannot be deleted here.');

        $this->deleteVoiceRecordings($user->getKey());

        $user->delete();

        return redirect()->route('teacher.dashboard')
            ->with('status', "Deleted {$user->name} and all of their chats.");
    }

    private function deleteVoiceRecordings(int $userId): void
    {
        $disk = (string) config('sentimeter.student_voice.disk', 'local');

        $paths = Message::query()
            ->whereHas('conversation', fn ($query) => $query->where('user_id', $userId))
            ->whereNotNull('voice_audio_path')
            ->pluck('voice_audio_path')
            ->all();

        if ($paths !== []) {
            Storage::disk($disk)->delete($paths);
        }
    }
}
