<?php

namespace Tests\Feature;

use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_reviews_page_renders(): void
    {
        $student = User::factory()->students()->create();

        $this->actingAs($student)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Your reviews');
    }

    #[Test]
    public function a_finished_chat_appears_waiting_for_review(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = $this->finishedConversation($student);

        $this->actingAs($student)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Waiting for your review')
            ->assertSee($conversation->title);
    }

    #[Test]
    public function a_chat_with_no_messages_is_not_offered_for_review(): void
    {
        $student = User::factory()->students()->create();

        $conversation = Conversation::factory()->forUser($student)->closed()->create();

        $this->actingAs($student)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertDontSee($conversation->title);
    }

    #[Test]
    public function a_student_can_review_a_chat(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->finishedConversation($student);

        $this->actingAs($student)
            ->post(route('reviews.store', $conversation), [
                'rating' => 5,
                'was_helpful' => true,
                'comment' => 'It actually listened, which helped.',
                'tags' => ['understood_me', 'felt_heard'],
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $review = Review::query()->sole();

        $this->assertSame(5, $review->rating);
        $this->assertTrue($review->was_helpful);
        $this->assertSame('positive', $review->sentiment);
        $this->assertSame(['understood_me', 'felt_heard'], $review->tags);
        $this->assertNotNull($review->reviewed_at);
    }

    #[Test]
    public function reviewing_a_chat_twice_updates_it_rather_than_duplicating(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->finishedConversation($student);

        $this->actingAs($student)->post(route('reviews.store', $conversation), [
            'rating' => 5,
            'was_helpful' => true,
        ]);

        $this->actingAs($student)->post(route('reviews.store', $conversation), [
            'rating' => 2,
            'was_helpful' => false,
            'comment' => 'It did not help.',
        ]);

        $this->assertSame(1, Review::query()->count());

        $review = Review::query()->sole();

        $this->assertSame(2, $review->rating);
        $this->assertSame('negative', $review->sentiment);
    }

    #[Test]
    public function a_low_rating_is_recorded_as_negative_even_if_marked_helpful(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->finishedConversation($student);

        $this->actingAs($student)->post(route('reviews.store', $conversation), [
            'rating' => 2,
            'was_helpful' => true,
        ]);

        // The sentiment is derived from the rating, not taken on trust, so a low
        // score cannot be filed as positive.
        $this->assertSame('negative', Review::query()->sole()->sentiment);
    }

    #[Test]
    public function a_middling_rating_is_recorded_as_neutral(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->finishedConversation($student);

        $this->actingAs($student)->post(route('reviews.store', $conversation), ['rating' => 3]);

        $this->assertSame('neutral', Review::query()->sole()->sentiment);
    }

    #[Test]
    public function a_review_needs_a_rating_between_one_and_five(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->finishedConversation($student);

        $this->actingAs($student)
            ->post(route('reviews.store', $conversation), ['rating' => 9])
            ->assertSessionHasErrors('rating');
    }

    #[Test]
    public function an_unknown_tag_is_rejected(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->finishedConversation($student);

        $this->actingAs($student)
            ->post(route('reviews.store', $conversation), [
                'rating' => 4,
                'tags' => ['not_a_real_tag'],
            ])
            ->assertSessionHasErrors('tags.0');
    }

    #[Test]
    public function a_student_cannot_review_someone_elses_chat(): void
    {
        $owner = User::factory()->students()->create();
        $intruder = User::factory()->students()->create();
        $conversation = $this->finishedConversation($owner);

        $this->actingAs($intruder)
            ->post(route('reviews.store', $conversation), ['rating' => 1])
            ->assertForbidden();

        $this->assertSame(0, Review::query()->count());
    }

    #[Test]
    public function a_guest_cannot_review(): void
    {
        $conversation = $this->finishedConversation(User::factory()->students()->create());

        $this->postJson(route('reviews.store', $conversation), ['rating' => 5])
            ->assertUnauthorized();
    }

    #[Test]
    public function an_already_reviewed_chat_leaves_the_pending_list(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->finishedConversation($student);

        $this->actingAs($student)
            ->get(route('reviews.index'))
            ->assertSee($conversation->title);

        $this->actingAs($student)->post(route('reviews.store', $conversation), ['rating' => 4]);

        // The title is still listed under "reviews you have left", but the chat
        // must no longer be asking for one.
        $this->actingAs($student)
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertDontSee('Waiting for your review')
            ->assertSee('Reviews you have left');
    }

    /**
     * A closed chat with one student turn, which is what a review can be left on.
     */
    private function finishedConversation(User $student): Conversation
    {
        $conversation = Conversation::factory()->forUser($student)->create([
            'title' => 'Nobody will talk to me',
        ]);

        $conversation->appendMessage(new Message([
            'role' => MessageRole::Student,
            'content' => 'Nobody will talk to me at break.',
        ]));

        $conversation->appendMessage(new Message([
            'role' => MessageRole::Assistant,
            'content' => 'That sounds lonely. Can you tell me more?',
        ]));

        $conversation->close(Conversation::TRIGGER_MANUAL);

        return $conversation->refresh();
    }
}
