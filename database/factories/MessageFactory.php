<?php

namespace Database\Factories;

use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'role' => MessageRole::Student->value,
            'content' => fake()->sentence(),
            'is_voice' => false,
            'voice_confidence' => null,
            'voice_locale' => null,
            'voice_audio_path' => null,
            'voice_audio_mime' => null,
            'voice_audio_size' => null,
            'emotion' => null,
            'risk_score' => null,
            'risk_flags' => null,
        ];
    }

    public function student(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => MessageRole::Student->value,
        ]);
    }

    public function assistant(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => MessageRole::Assistant->value,
            'emotion' => null,
            'risk_score' => null,
            'risk_flags' => null,
        ]);
    }

    /**
     * A turn that came in through the microphone rather than the keyboard.
     */
    public function voice(?float $confidence = 0.92, string $locale = 'en-GB'): static
    {
        return $this->state(fn (array $attributes) => [
            'is_voice' => true,
            'voice_confidence' => $confidence,
            'voice_locale' => $locale,
        ]);
    }

    public function withSignal(?Emotion $emotion = null, ?int $riskScore = null, array $flags = []): static
    {
        return $this->state(fn (array $attributes) => [
            'emotion' => $emotion?->value,
            'risk_score' => $riskScore,
            'risk_flags' => $flags ?: null,
        ]);
    }
}
