<?php

namespace App\Policies;

use App\Models\ChatAnalysis;
use App\Models\User;

class ChatAnalysisPolicy
{
    /**
     * Reviewing a student's chat transcript is a staff-only action.
     */
    public function viewAny(User $user): bool
    {
        return $user->canReviewChats();
    }

    public function view(User $user, ChatAnalysis $analysis): bool
    {
        return $user->canReviewChats();
    }

    /**
     * Acknowledging an analysis records that a human has seen it.
     */
    public function update(User $user, ChatAnalysis $analysis): bool
    {
        return $user->canReviewChats();
    }

    public function delete(User $user, ChatAnalysis $analysis): bool
    {
        return false;
    }
}
