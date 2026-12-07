<?php

namespace Tests\Feature;

use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\FakeAiGateway;
use Tests\TestCase;

class ChatTurnTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_student_can_send_a_typed_message_and_get_a_reply(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('That sounds really tough. Can you tell me more?');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload([
            'emotion' => Emotion::Sadness->value,
            'emotion_score' => 60,
        ]));

        $response = $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'I had a bad day at school.',
            ]);

        $response->assertOk()
            ->assertJsonPath('student_message.role', MessageRole::Student->value)
            ->assertJsonPath('student_message.content', 'I had a bad day at school.')
            ->assertJsonPath('assistant_message.role', MessageRole::Assistant->value)
            ->assertJsonPath('emotion.label', 'Sadness');

        $this->assertDatabaseCount('messages', 2);
    }

    #[Test]
    public function the_sentiment_of_each_turn_is_stored(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('I hear you.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload([
            'emotion' => Emotion::Loneliness->value,
            'bully_score' => 45,
            'bully_categories' => [BullyCategory::Exclusion->value],
        ]));

        $this->actingAs($student)->postJson(route('chat.messages.store', $conversation), [
            'content' => 'Nobody wants to sit with me any more.',
        ])->assertOk();

        $message = $conversation->messages()->authoredByStudent()->sole();

        $this->assertSame(Emotion::Loneliness, $message->emotion);
        $this->assertSame(45, $message->risk_score);
        $this->assertContains(BullyCategory::Exclusion->value, $message->risk_flags);
    }

    #[Test]
    public function a_voice_turn_records_that_it_was_spoken(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Thank you for telling me.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        $this->actingAs($student)->postJson(route('chat.messages.store', $conversation), [
            'content' => 'The people in my year keep making fun of me.',
            'is_voice' => true,
            'voice_confidence' => 0.86,
            'voice_locale' => 'en-GB',
        ])->assertOk();

        $message = $conversation->messages()->authoredByStudent()->sole();

        $this->assertTrue($message->is_voice);
        $this->assertSame(0.86, $message->voice_confidence);
        $this->assertSame('en-GB', $message->voice_locale);
    }

    #[Test]
    public function crisis_language_always_reaches_the_student(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        // A model reply that completely ignores the crisis. The safeguarding
        // guidance must still be prepended.
        $this->fakeChatReply('That is a very interesting question.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        $response = $this->actingAs($student)->postJson(route('chat.messages.store', $conversation), [
            'content' => 'I think about killing myself a lot.',
        ]);

        $response->assertOk()->assertJsonPath('needs_crisis_support', true);

        $reply = $conversation->messages()->where('role', MessageRole::Assistant)->sole()->content;

        $this->assertStringContainsString('trusted adult', $reply);
        $this->assertStringContainsString('emergency services', $reply);
    }

    #[Test]
    public function a_bullying_disclosure_prompts_the_student_to_tell_an_adult(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Thank you for telling me.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload([
            'emotion' => Emotion::Shame->value,
            'bully_score' => 70,
            'bully_categories' => [BullyCategory::NameCalling->value],
        ]));

        $reply = $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'They call me a stupid idiot every single day.',
            ])
            ->assertOk()
            ->json('assistant_message.content');

        $this->assertStringContainsString('trusted adult', $reply);
    }

    #[Test]
    public function a_still_reply_is_left_untouched(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Glad the test went better.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload([
            'emotion' => Emotion::Happiness->value,
        ]));

        $reply = $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'I got most of the maths right today.',
            ])
            ->assertOk()
            ->json('assistant_message.content');

        $this->assertSame('Glad the test went better.', $reply);
    }

    #[Test]
    public function a_still_student_gets_no_risk_warning(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Nice one.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload([
            'emotion' => Emotion::Neutral->value,
            'bully_score' => 0,
        ]));

        $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'Can you help me with my history homework?',
            ])
            ->assertOk()
            ->assertJsonPath('needs_crisis_support', false)
            ->assertJsonPath('risk_score', 0);
    }

    #[Test]
    public function the_student_still_gets_a_safe_reply_when_the_model_is_down(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->mockGatewayFailure();

        $response = $this->actingAs($student)->postJson(route('chat.messages.store', $conversation), [
            'content' => 'They keep calling me a stupid idiot and I feel so alone.',
        ]);

        $response->assertOk()->assertJsonPath('degraded', true);

        $reply = $conversation->messages()->where('role', MessageRole::Assistant)->sole()->content;

        // The lexicon saw the name calling and the loneliness on its own, so the
        // safeguarding guidance still reaches the student with the model offline.
        $this->assertStringContainsString('trusted adult', $reply);
    }

    #[Test]
    public function an_unalarming_message_gets_a_plain_fallback_reply(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->mockGatewayFailure();

        $reply = $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'What time does the library open?',
            ])
            ->assertOk()
            ->json('assistant_message.content');

        $this->assertStringContainsString('trouble connecting', $reply);
        $this->assertStringNotContainsString('trusted adult', $reply);
    }

    #[Test]
    public function a_down_model_still_escalates_crisis_language(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->mockGatewayFailure();

        $this->actingAs($student)->postJson(route('chat.messages.store', $conversation), [
            'content' => 'I want to end my life.',
        ])->assertOk();

        $reply = $conversation->messages()->where('role', MessageRole::Assistant)->sole()->content;

        $this->assertStringContainsString('trusted adult', $reply);
        $this->assertStringContainsString('emergency services', $reply);
    }

    #[Test]
    public function the_first_message_names_the_conversation(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Thanks for sharing that.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        $this->actingAs($student)->postJson(route('chat.messages.store', $conversation), [
            'content' => 'Nobody will talk to me at break today.',
        ])->assertOk();

        $conversation->refresh();

        $this->assertSame('Nobody will talk to me at break today.', $conversation->title);
    }

    #[Test]
    public function a_student_cannot_post_into_someone_elses_conversation(): void
    {
        Queue::fake();

        $owner = User::factory()->students()->create();
        $intruder = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($owner)->create();

        $this->actingAs($intruder)
            ->postJson(route('chat.messages.store', $conversation), ['content' => 'hello'])
            ->assertForbidden();

        $this->assertDatabaseCount('messages', 0);
    }

    #[Test]
    public function a_guest_cannot_read_or_write_any_chat(): void
    {
        $conversation = Conversation::factory()->create();

        $this->get(route('chat.show', $conversation))->assertRedirect(route('login'));
        $this->postJson(route('chat.messages.store', $conversation), ['content' => 'hi'])
            ->assertUnauthorized();
    }

    #[Test]
    public function a_message_must_not_be_empty(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), ['content' => '   '])
            ->assertJsonValidationErrors('content');
    }

    #[Test]
    public function a_typed_message_is_length_limited_but_a_spoken_one_is_not(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Okay.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        // Speech recognition returns whole sentences, so the typed ceiling does
        // not apply to a voice turn.
        $long = str_repeat('a', (int) config('centimiter.chat.max_input_length') + 50);

        $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => $long,
                'is_voice' => true,
            ])
            ->assertOk();
    }

    #[Test]
    public function a_finished_chat_cannot_receive_more_messages(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->closed()->analysed()->create();

        $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), ['content' => 'one more thing'])
            ->assertForbidden();
    }

    #[Test]
    public function the_model_receives_the_persona_and_the_student_details(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create([
            'name' => 'Amara',
            'grade_level' => '10',
            'section' => 'B',
            'school_name' => 'Riverside High School',
        ]);
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Thanks.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        $this->actingAs($student)->postJson(route('chat.messages.store', $conversation), [
            'content' => 'Hello',
        ])->assertOk();

        $systemPrompt = $this->gateway->prompts()[0][0]['content'];

        $this->assertStringContainsString('Amara', $systemPrompt);
        $this->assertStringContainsString('10 B', $systemPrompt);
        $this->assertStringContainsString('Riverside High School', $systemPrompt);

        $lowered = mb_strtolower($systemPrompt);
        $this->assertStringContainsString('not a therapist', $lowered);
        $this->assertStringContainsString('do not investigate', $lowered);
        $this->assertStringContainsString('do not promise secrecy', $lowered);
        // The lexicon hint is passed to the model but must not be read back to
        // the student as if it were a diagnosis.
        $this->assertStringContainsString('do not read it out', $lowered);
    }

    #[Test]
    public function the_chat_page_shows_mito_avatar_and_voice_options(): void
    {
        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $html = $this->actingAs($student)->get(route('chat.show', $conversation))->assertOk()->getContent();

        $this->assertStringContainsString(config('centimiter.agent_avatar'), $html);
        $this->assertStringContainsString(route('speech'), $html);
        // The voice options row was removed for a cleaner composer, and the
        // footer stays off the immersive conversation screen.
        $this->assertStringNotContainsString('data-mito-voice', $html);
        $this->assertStringNotContainsString('data-voice-engine', $html);
        $this->assertStringNotContainsString('automated wellbeing support tool', $html);
    }

    #[Test]
    public function safeguarding_is_not_repeated_when_the_model_already_said_it(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        // The model already guided the student to an adult in its own words,
        // so no robotic prefix may be stacked on top of it.
        $this->fakeChatReply('I’m really sorry. Please tell a trusted adult at school, okay? I’m here with you.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload([
            'emotion' => Emotion::Sadness->value,
            'bully_score' => 70,
            'bully_categories' => [BullyCategory::NameCalling->value],
        ]));

        $reply = $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'They call me a stupid idiot every single day.',
            ])
            ->assertOk()
            ->json('assistant_message.content');

        $this->assertSame('I’m really sorry. Please tell a trusted adult at school, okay? I’m here with you.', $reply);
    }

    #[Test]
    public function the_safeguarding_prefix_is_short_and_said_only_once(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Thank you for telling me.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload([
            'emotion' => Emotion::Sadness->value,
            'bully_score' => 70,
            'bully_categories' => [BullyCategory::NameCalling->value],
        ]));

        $reply = $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'They call me a stupid idiot every single day.',
            ])
            ->assertOk()
            ->json('assistant_message.content');

        // One short human opener, and "trusted adult" appears exactly once —
        // never the same lecture twice.
        $this->assertSame(1, substr_count(mb_strtolower($reply), 'trusted adult'));
        $this->assertLessThan(500, mb_strlen($reply));
    }
}
