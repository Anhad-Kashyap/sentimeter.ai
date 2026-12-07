<?php

namespace App\Services\Chat;

use App\Models\ChatAnalysis;
use App\Models\User;

/**
 * Decides who hears about a given analysis.
 *
 * Policy (no domain needed, works with a single Gmail sender):
 * - the chatter is a teacher -> the report goes to that teacher's own login
 *   email only.
 * - the chatter is a student -> the report goes to the parent's second email
 *   (`users.guardian_email`, mandatory at student sign-up) only. The student's
 *   own address is used as a fallback when no guardian address is stored, so a
 *   report is never silently dropped.
 *
 * `sentimeter.report.to_teachers` / `to_student` act as master switches for the
 * two channels, and `teachers_high_risk_only` still suppresses calm reports, so
 * a deployment can change the policy without a code change.
 */
class ReportRecipients
{
    /**
     * @return list<string> Unique, de-duplicated, in a stable order.
     */
    public function for(ChatAnalysis $analysis): array
    {
        $user = $analysis->user;

        if (! $user instanceof User) {
            return [];
        }

        if ($user->canReviewChats()) {
            if (! (bool) config('sentimeter.report.to_teachers')) {
                return [];
            }

            if (
                (bool) config('sentimeter.report.teachers_high_risk_only')
                && ! $analysis->risk_level->needsHumanAttention()
            ) {
                return [];
            }

            return array_values(array_unique(array_filter([$user->email])));
        }

        if (! (bool) config('sentimeter.report.to_student')) {
            return [];
        }

        if (
            (bool) config('sentimeter.report.teachers_high_risk_only')
            && ! $analysis->risk_level->needsHumanAttention()
        ) {
            return [];
        }

        return array_values(array_unique(array_filter([
            $user->guardian_email ?: $user->email,
        ])));
    }
}
