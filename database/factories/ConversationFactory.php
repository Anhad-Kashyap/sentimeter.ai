<?php

namespace Database\Factories;

use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->students(),
            'title' => Conversation::DEFAULT_TITLE,
            'status' => ConversationStatus::Active->value,
            'trigger' => null,
            'message_count' => 0,
            'last_message_at' => now(),
            'idle_since' => null,
            'closed_at' => null,
            'analyzed_at' => null,
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user->id,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ConversationStatus::Closed->value,
            'trigger' => Conversation::TRIGGER_MANUAL,
            'closed_at' => now(),
        ]);
    }

    /**
     * A thread that stopped talking long enough ago to be swept up.
     */
    public function idleFor(int $minutes): static
    {
        return $this->state(fn (array $attributes) => [
            'last_message_at' => now()->subMinutes($minutes),
            'idle_since' => now()->subMinutes($minutes),
        ]);
    }

    public function analysed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ConversationStatus::Closed->value,
            'analyzed_at' => now(),
        ]);
    }
}
