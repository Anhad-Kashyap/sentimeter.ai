<?php

namespace Tests\Unit;

use App\Enums\Emotion;
use App\Enums\RiskLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RiskLevelTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function scoreProvider(): array
    {
        return [
            'no risk' => [0, RiskLevel::Low->value],
            'just under moderate' => [29, RiskLevel::Low->value],
            'at moderate' => [30, RiskLevel::Moderate->value],
            'between moderate and high' => [59, RiskLevel::Moderate->value],
            'at high' => [60, RiskLevel::High->value],
            'between high and critical' => [84, RiskLevel::High->value],
            'at critical' => [85, RiskLevel::Critical->value],
            'maximum' => [100, RiskLevel::Critical->value],
        ];
    }

    #[Test]
    #[DataProvider('scoreProvider')]
    public function a_score_maps_to_the_configured_threshold(int $score, string $expected): void
    {
        $this->assertSame($expected, RiskLevel::fromScore($score)->value);
    }

    #[Test]
    public function only_low_risk_does_not_need_attention(): void
    {
        $this->assertFalse(RiskLevel::Low->needsHumanAttention());
        $this->assertTrue(RiskLevel::Moderate->needsHumanAttention());
        $this->assertTrue(RiskLevel::High->needsHumanAttention());
        $this->assertTrue(RiskLevel::Critical->needsHumanAttention());
    }

    #[Test]
    public function every_level_has_a_label_and_badge_classes(): void
    {
        foreach (RiskLevel::cases() as $level) {
            $this->assertNotSame('', $level->label());
            $this->assertStringContainsString('ring-', $level->badgeClasses());
        }
    }

    #[Test]
    public function every_emotion_has_a_label_emoji_and_colour(): void
    {
        foreach (Emotion::cases() as $emotion) {
            $this->assertNotSame('', $emotion->label());
            $this->assertNotSame('', $emotion->emoji());
            $this->assertStringStartsWith('text-', $emotion->textClasses());
        }
    }

    #[Test]
    public function the_emotion_vocabulary_is_stable(): void
    {
        // Stored scores are compared across students and over time, so this list
        // is part of the report format rather than an implementation detail.
        $this->assertSame([
            'anger', 'sadness', 'depression', 'happiness', 'anxiety', 'fear',
            'shame', 'loneliness', 'stress', 'hope', 'gratitude', 'neutral',
        ], Emotion::values());
    }
}
