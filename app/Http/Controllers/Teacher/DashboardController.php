<?php

namespace App\Http\Controllers\Teacher;

use App\Enums\Emotion;
use App\Enums\RiskLevel;
use App\Http\Controllers\Controller;
use App\Models\ChatAnalysis;
use App\Models\Conversation;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ChatAnalysis::class);

        $analyses = ChatAnalysis::query()
            ->completed()
            ->with(['user', 'conversation'])
            ->when($request->filled('risk'), fn ($query) => $query->where('risk_level', $request->string('risk')))
            ->when($request->filled('class'), fn ($query) => $query->whereHas(
                'user',
                fn ($users) => $users->where('grade_level', $request->string('class')),
            ))
            ->when($request->boolean('unacknowledged'), fn ($query) => $query->whereNull('acknowledged_at'))
            ->orderByDesc('bully_score')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('teacher.dashboard', [
            'analyses' => $analyses,
            'stats' => $this->stats(),
            'emotionBreakdown' => $this->emotionBreakdown(),
            'filters' => [
                'risk' => $request->string('risk')->toString(),
                'class' => $request->string('class')->toString(),
                'unacknowledged' => $request->boolean('unacknowledged'),
            ],
            'riskLevels' => RiskLevel::cases(),
            'classes' => User::query()->students()->whereNotNull('grade_level')->distinct()->orderBy('grade_level')->pluck('grade_level'),
        ]);
    }

    /**
     * Headline counts for the dashboard cards.
     *
     * @return array<string, int>
     */
    private function stats(): array
    {
        return [
            'students' => User::query()->students()->count(),
            'conversations' => Conversation::query()->count(),
            'reports' => ChatAnalysis::query()->completed()->count(),
            'awaiting_review' => ChatAnalysis::query()->completed()->awaitingReview()->count(),
            'high_risk' => ChatAnalysis::query()->completed()->whereIn('risk_level', [
                RiskLevel::High,
                RiskLevel::Critical,
            ])->count(),
            'critical' => ChatAnalysis::query()->completed()->where('risk_level', RiskLevel::Critical)->count(),
            'unreported' => ChatAnalysis::query()->completed()->unreported()->count(),
            'negative_reviews' => Review::query()->negative()->count(),
        ];
    }

    /**
     * How often each emotion appears across analysed chats.
     *
     * Computed over stored reports rather than live messages so the whole
     * emotion vocabulary is present, which keeps the bars comparable.
     *
     * @return Collection<int, array{emotion: Emotion, total: int, chats: int}>
     */
    private function emotionBreakdown(): Collection
    {
        $totals = array_fill_keys(Emotion::values(), 0);
        $chats = array_fill_keys(Emotion::values(), 0);

        ChatAnalysis::query()
            ->completed()
            ->cursor()
            ->each(function (ChatAnalysis $analysis) use (&$totals, &$chats): void {
                foreach ($analysis->emotions ?? [] as $label => $score) {
                    $score = (int) $score;

                    if ($score < 25 || ! isset($totals[$label])) {
                        continue;
                    }

                    $totals[$label] += $score;
                    $chats[$label]++;
                }
            });

        return collect(Emotion::values())
            ->map(fn (string $label): array => [
                'emotion' => Emotion::from($label),
                'total' => $totals[$label],
                'chats' => $chats[$label],
            ])
            ->sortByDesc('total')
            ->values();
    }
}
