<?php

namespace App\Http\Controllers\Teacher;

use App\Enums\Emotion;
use App\Enums\RiskLevel;
use App\Http\Controllers\Controller;
use App\Models\ChatAnalysis;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A single student's wellbeing picture, assembled from their analysed chats.
 */
class StudentController extends Controller
{
    public function show(Request $request, User $user): View
    {
        abort_unless($user->isStudent(), 404);

        Gate::authorize('viewAny', ChatAnalysis::class);

        $analyses = ChatAnalysis::query()
            ->completed()
            ->whereBelongsTo($user)
            ->with('conversation')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        return view('teacher.student', [
            'student' => $user,
            'analyses' => $analyses,
            'summary' => $this->summaryFor($user),
        ]);
    }

    /**
     * The trend a teacher needs: worst risk seen, whether it is improving, and
     * which emotions dominate.
     *
     * @return array<string, mixed>
     */
    private function summaryFor(User $student): array
    {
        /** @var Collection<int, ChatAnalysis> $analyses */
        $analyses = ChatAnalysis::query()
            ->completed()
            ->whereBelongsTo($student)
            ->orderBy('id')
            ->get(['bully_score', 'risk_level', 'emotions', 'bully_detected', 'created_at']);

        $trend = $analyses->take(-5)->pluck('bully_score')->values();

        $emotions = array_fill_keys(Emotion::values(), 0);

        foreach ($analyses as $analysis) {
            foreach ($analysis->emotions ?? [] as $label => $score) {
                if (isset($emotions[$label])) {
                    $emotions[$label] += (int) $score;
                }
            }
        }

        arsort($emotions);

        $topEmotions = collect($emotions)
            ->filter(fn (int $total): bool => $total > 0)
            ->take(3)
            ->map(fn (int $total, string $label): array => [
                'emotion' => Emotion::from($label),
                'total' => $total,
            ])
            ->values();

        return [
            'chat_count' => $analyses->count(),
            'highest_risk' => $analyses->max('bully_score') ?? 0,
            'risk_level' => RiskLevel::fromScore($analyses->max('bully_score') ?? 0),
            'bullying_flags' => $analyses->where('bully_detected', true)->count(),
            'last_report_at' => $analyses->last()?->created_at,
            'trend' => $trend,
            'top_emotions' => $topEmotions,
        ];
    }
}
