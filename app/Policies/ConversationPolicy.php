<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    /**
     * Only the student who owns a thread can read it. Teachers reach transcripts
     * through an analysis, which is audited, rather than browsing every chat.
     */
    public function view(User $user, Conversation $conversation): bool
    {
        return $conversation->isOwnedBy($user);
    }

    /**
     * Adding a message to the thread.
     *
     * A thread that has already been analysed is closed to new messages, so a
     * student cannot keep talking on a chat a teacher has been alerted about.
     */
    public function update(User $user, Conversation $conversation): bool
    {
        return $conversation->isOwnedBy($user) && $conversation->analyzed_at === null;
    }

    /**
     * Ending the thread, so it gets analysed and reported.
     *
     * Ownership is the only requirement here. Re-reporting a chat that has
     * already been reported is a harmless no-op, and a student's browser may
     * legitimately report a chat the scheduled sweep got to first.
     */
    public function report(User $user, Conversation $conversation): bool
    {
        return $conversation->isOwnedBy($user);
    }

    public function delete(User $user, Conversation $conversation): bool
    {
        return $conversation->isOwnedBy($user);
    }
}
