<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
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
            'user_id' => User::factory()->students(),
            'rating' => fake()->numberBetween(3, 5),
            'was_helpful' => true,
            'sentiment' => 'positive',
            'comment' => fake()->sentence(10),
            'tags' => [],
            'reviewed_at' => now(),
        ];
    }

    public function forConversation(Conversation $conversation): static
    {
        return $this->state(fn (array $attributes) => [
            'conversation_id' => $conversation->id,
            'user_id' => $conversation->user_id,
        ]);
    }

    public function negative(): static
    {
        return $this->state(fn (array $attributes) => [
            'rating' => fake()->numberBetween(1, 2),
            'was_helpful' => false,
            'sentiment' => 'negative',
        ]);
    }
}
