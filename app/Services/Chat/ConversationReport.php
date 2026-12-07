<?php

namespace App\Services\Chat;

use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Enums\RiskLevel;
use Illuminate\Support\Collection;

/**
 * The reportable result of reading a whole conversation.
 *
 * Normalised and clamped before it reaches the database, so whatever the model
 * returns the stored analysis always has a complete emotion map, a 0-100 risk
 * score, and a risk level consistent with it.
 */
final readonly class ConversationReport
{
    /**
     * @param  array<string, int>  $emotions
     * @param  list<array{message_id: int|null, emotion: Emotion, score: int}>  $emotionTimeline
     * @param  list<BullyCategory>  $bullyCategories
     * @param  list<array{quote: string, category: BullyCategory|null, why: string|null}>  $keyQuotes
     * @param  list<string>  $recommendations
     */
    public function __construct(
        public string $summary,
        public array $emotions,
        public Emotion $dominantEmotion,
        public int $dominantEmotionScore,
        public array $emotionTimeline,
        public bool $bullyDetected,
        public int $bullyScore,
        public array $bullyCategories,
        public array $keyQuotes,
        public array $recommendations,
        public string $model,
    ) {}

    public function riskLevel(): RiskLevel
    {
        return RiskLevel::fromScore($this->bullyScore);
    }

    public function needsAttention(): bool
    {
        return $this->bullyDetected || $this->riskLevel()->needsHumanAttention();
    }

    /**
     * Emotions ordered strongest first, for the dashboard chips.
     *
     * @return Collection<int, array{emotion: Emotion, score: int}>
     */
    public function rankedEmotions(): Collection
    {
        $entries = collect($this->emotions)
            ->map(fn (int $score, string $label): array => [
                'emotion' => Emotion::tryFrom($label) ?? Emotion::Neutral,
                'score' => $score,
            ]);

        return $entries
            ->sortByDesc('score')
            ->values();
    }
}
