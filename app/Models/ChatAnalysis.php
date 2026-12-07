<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Enums\RiskLevel;
use Database\Factories\ChatAnalysisFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

#[Fillable([
    'conversation_id',
    'user_id',
    'status',
    'emotions',
    'dominant_emotion',
    'dominant_emotion_score',
    'emotion_timeline',
    'bully_detected',
    'bully_score',
    'risk_level',
    'bully_categories',
    'key_quotes',
    'summary',
    'recommendations',
    'model_used',
    'analyzed_at',
    'report_emailed_at',
    'report_recipients',
    'acknowledged_by',
    'acknowledged_at',
    'teacher_note',
])]
class ChatAnalysis extends Model
{
    /** @use HasFactory<ChatAnalysisFactory> */
    use HasFactory;

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function acknowledgedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    protected function casts(): array
    {
        return [
            'status' => AnalysisStatus::class,
            'emotions' => 'array',
            'emotion_timeline' => 'array',
            'bully_detected' => 'boolean',
            'bully_score' => 'integer',
            'dominant_emotion' => Emotion::class,
            'dominant_emotion_score' => 'integer',
            'risk_level' => RiskLevel::class,
            'bully_categories' => 'array',
            'key_quotes' => 'array',
            'recommendations' => 'array',
            'report_recipients' => 'array',
            'analyzed_at' => 'datetime',
            'report_emailed_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function completed(Builder $query): Builder
    {
        return $query->where('status', AnalysisStatus::Completed);
    }

    #[Scope]
    protected function needingAttention(Builder $query): Builder
    {
        return $query->whereIn('risk_level', [
            RiskLevel::Moderate,
            RiskLevel::High,
            RiskLevel::Critical,
        ]);
    }

    #[Scope]
    protected function awaitingReview(Builder $query): Builder
    {
        return $query->whereNull('acknowledged_at');
    }

    #[Scope]
    protected function unreported(Builder $query): Builder
    {
        return $query->whereNull('report_emailed_at');
    }

    /**
     * Emotions present in this analysis, strongest first.
     *
     * @return Collection<int, array{emotion: Emotion, score: int}>
     */
    public function rankedEmotions(): Collection
    {
        $emotions = collect($this->emotions ?? [])
            ->map(fn (mixed $score, string $label): array => [
                'emotion' => Emotion::tryFrom($label) ?? Emotion::Neutral,
                'score' => (int) $score,
            ])
            ->sortByDesc('score')
            ->values();

        return $emotions;
    }

    /**
     * @return Collection<int, BullyCategory>
     */
    public function bullyCategoryList(): Collection
    {
        return collect($this->bully_categories ?? [])
            ->map(fn (mixed $category): BullyCategory => BullyCategory::from((string) $category))
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, string>
     */
    public function recommendationList(): Collection
    {
        return collect($this->recommendations ?? [])
            ->map(static fn (mixed $recommendation): string => (string) $recommendation)
            ->filter()
            ->values();
    }

    public function wasReported(): bool
    {
        return $this->report_emailed_at !== null;
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged_at !== null;
    }
}
