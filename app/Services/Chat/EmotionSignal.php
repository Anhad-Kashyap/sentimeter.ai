<?php

namespace App\Services\Chat;

use App\Enums\BullyCategory;
use App\Enums\Emotion;

/**
 * The emotional and safety read of a single piece of student text.
 *
 * Produced by the lexicon scanner on every turn, because it costs nothing and
 * is available even when the model gateway is down. The AI's own reply then
 * reads this signal and adjusts how it responds.
 */
final readonly class EmotionSignal
{
    /**
     * @param  list<BullyCategory>  $flags
     * @param  list<string>  $matchedPhrases
     */
    public function __construct(
        public Emotion $emotion,
        public int $riskScore = 0,
        public array $flags = [],
        public array $matchedPhrases = [],
        public bool $needsCrisisSupport = false,
    ) {}

    /**
     * Whether this turn should change how the AI replies.
     *
     * The threshold is passed in rather than read from config so this value
     * object stays free of framework dependencies and can be constructed in a
     * plain unit test.
     *
     * @param  int  $flagScore  The score at which a single turn is flagged.
     */
    public function isConcerning(int $flagScore): bool
    {
        return $this->riskScore >= $flagScore || $this->emotion->needsAttention();
    }

    public static function neutral(): self
    {
        return new self(emotion: Emotion::Neutral);
    }

    /**
     * @param  list<BullyCategory>  $flags
     * @param  list<string>  $matchedPhrases
     */
    public function withRisk(int $riskScore, array $flags, bool $needsCrisisSupport = false): self
    {
        return new self(
            emotion: $this->emotion,
            riskScore: $riskScore,
            flags: $flags,
            matchedPhrases: $this->matchedPhrases,
            needsCrisisSupport: $needsCrisisSupport,
        );
    }

    public function hasFlag(BullyCategory $category): bool
    {
        return in_array($category, $this->flags, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'emotion' => $this->emotion->value,
            'risk_score' => $this->riskScore,
            'risk_flags' => array_map(
                static fn (BullyCategory $category): string => $category->value,
                $this->flags,
            ),
            'needs_crisis_support' => $this->needsCrisisSupport,
        ];
    }
}
