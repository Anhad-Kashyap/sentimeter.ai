<?php

namespace Database\Factories;

use App\Enums\AnalysisStatus;
use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Enums\RiskLevel;
use App\Models\ChatAnalysis;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatAnalysis>
 */
class ChatAnalysisFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $emotions = array_fill_keys(Emotion::values(), 5);

        return [
            'conversation_id' => Conversation::factory(),
            'user_id' => User::factory()->students(),
            'status' => AnalysisStatus::Completed->value,
            'emotions' => array_merge($emotions, [Emotion::Neutral->value => 60]),
            'dominant_emotion' => Emotion::Neutral->value,
            'dominant_emotion_score' => 60,
            'emotion_timeline' => [
                ['message_id' => 1, 'emotion' => Emotion::Neutral->value, 'score' => 60],
            ],
            'bully_detected' => false,
            'bully_score' => 4,
            'risk_level' => RiskLevel::Low->value,
            'bully_categories' => [],
            'key_quotes' => [],
            'summary' => fake()->sentence(12),
            'recommendations' => [],
            'model_used' => config('sentimeter.gateway.model'),
            'analyzed_at' => now(),
            'report_emailed_at' => null,
            'report_recipients' => null,
            'acknowledged_by' => null,
            'acknowledged_at' => null,
            'teacher_note' => null,
        ];
    }

    /**
     * A completed analysis for one conversation, with the student aligned.
     */
    public function forConversation(Conversation $conversation): static
    {
        return $this->state(fn (array $attributes) => [
            'conversation_id' => $conversation->id,
            'user_id' => $conversation->user_id,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AnalysisStatus::Pending->value,
            'analyzed_at' => null,
        ]);
    }

    /**
     * A chat where a student is being targeted, ready for the review queue.
     */
    public function atRisk(int $score = 78, RiskLevel $level = RiskLevel::High): static
    {
        $emotions = array_fill_keys(Emotion::values(), 8);

        return $this->state(fn (array $attributes) => [
            'emotions' => array_merge($emotions, [
                Emotion::Sadness->value => $score,
                Emotion::Depression->value => $score - 5,
                Emotion::Anger->value => $score - 20,
                Emotion::Happiness->value => 2,
            ]),
            'dominant_emotion' => Emotion::Sadness->value,
            'dominant_emotion_score' => $score,
            'bully_detected' => true,
            'bully_score' => $score,
            'risk_level' => $level->value,
            'bully_categories' => [BullyCategory::NameCalling->value, BullyCategory::Exclusion->value],
            'key_quotes' => [
                ['quote' => 'They call me names every single day.', 'category' => BullyCategory::NameCalling->value],
            ],
            'recommendations' => ['Check in with the student within 24 hours.'],
        ]);
    }

    public function reported(): static
    {
        return $this->state(fn (array $attributes) => [
            'report_emailed_at' => now(),
            'report_recipients' => ['teacher@example.com'],
        ]);
    }
}
