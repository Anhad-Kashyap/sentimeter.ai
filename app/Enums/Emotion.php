<?php

namespace App\Enums;

/**
 * The emotion vocabulary used across chat scanning and full-conversation
 * analysis. The model is constrained to these keys so stored scores stay
 * comparable between students and across time.
 */
enum Emotion: string
{
    case Anger = 'anger';
    case Sadness = 'sadness';
    case Depression = 'depression';
    case Happiness = 'happiness';
    case Anxiety = 'anxiety';
    case Fear = 'fear';
    case Shame = 'shame';
    case Loneliness = 'loneliness';
    case Stress = 'stress';
    case Hope = 'hope';
    case Gratitude = 'gratitude';
    case Neutral = 'neutral';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function emoji(): string
    {
        return match ($this) {
            self::Anger => '😠',
            self::Sadness => '😢',
            self::Depression => '🩶',
            self::Happiness => '😊',
            self::Anxiety => '😰',
            self::Fear => '😨',
            self::Shame => '😳',
            self::Loneliness => '🫥',
            self::Stress => '😖',
            self::Hope => '🌱',
            self::Gratitude => '🙏',
            self::Neutral => '😐',
        };
    }

    /**
     * Tailwind text colour for the emotion chip.
     */
    public function textClasses(): string
    {
        return match ($this) {
            self::Happiness, self::Hope, self::Gratitude => 'text-emerald-600',
            self::Anger => 'text-rose-600',
            self::Sadness, self::Depression, self::Loneliness => 'text-sky-700',
            self::Anxiety, self::Fear, self::Stress => 'text-amber-600',
            self::Shame => 'text-purple-600',
            self::Neutral => 'text-slate-500',
        };
    }

    /**
     * Emotions a school wellbeing team should be notified about.
     *
     * @return list<self>
     */
    public static function concernList(): array
    {
        return [self::Anger, self::Depression, self::Sadness, self::Shame, self::Loneliness, self::Fear];
    }

    public function needsAttention(): bool
    {
        return in_array($this, self::concernList(), true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $emotion): string => $emotion->value, self::cases());
    }
}
