<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\FakeAiGateway;
use Tests\TestCase;

class VoiceAudioTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_voice_turn_can_store_its_audio_recording(): void
    {
        Queue::fake();
        Storage::fake('local');

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Thank you for telling me.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        $response = $this->actingAs($student)->post(route('chat.messages.store', $conversation), [
            'content' => 'Spoken words here.',
            'is_voice' => true,
            'voice_confidence' => 0.9,
            'voice_locale' => 'en-GB',
            'voice_audio' => UploadedFile::fake()->create('voice.webm', 50, 'audio/webm'),
        ]);

        $response->assertOk()
            ->assertJsonPath('student_message.is_voice', true)
            ->assertJsonPath('student_message.has_voice_audio', true);

        $message = $conversation->messages()->authoredByStudent()->sole();

        $this->assertTrue($message->hasVoiceAudio());
        Storage::disk('local')->assertExists($message->voice_audio_path);
    }

    #[Test]
    public function a_transcript_only_voice_turn_still_works(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Thank you.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        $this->actingAs($student)->postJson(route('chat.messages.store', $conversation), [
            'content' => 'Spoken without recording.',
            'is_voice' => true,
        ])->assertOk()
            ->assertJsonPath('student_message.has_voice_audio', false);
    }

    #[Test]
    public function the_owner_teacher_and_admin_can_play_the_recording(): void
    {
        Storage::fake('local');

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();
        $message = Message::factory()->for($conversation, 'conversation')->voice()->create([
            'voice_audio_path' => UploadedFile::fake()->create('voice.webm', 10, 'audio/webm')
                ->store("voice-messages/{$conversation->getKey()}", 'local'),
            'voice_audio_mime' => 'audio/webm',
            'voice_audio_size' => 1024,
        ]);

        $url = route('messages.audio', $message);

        $this->actingAs($student)->get($url)->assertOk();

        $this->actingAs(User::factory()->teachers()->create())->get($url)->assertOk();
        $this->actingAs(User::factory()->admins()->create())->get($url)->assertOk();
    }

    #[Test]
    public function strangers_and_guests_cannot_play_the_recording(): void
    {
        Storage::fake('local');

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();
        $message = Message::factory()->for($conversation, 'conversation')->voice()->create([
            'voice_audio_path' => UploadedFile::fake()->create('voice.webm', 10, 'audio/webm')
                ->store("voice-messages/{$conversation->getKey()}", 'local'),
            'voice_audio_mime' => 'audio/webm',
            'voice_audio_size' => 1024,
        ]);

        $url = route('messages.audio', $message);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->students()->create())->get($url)->assertForbidden();
    }

    #[Test]
    public function an_invalid_audio_upload_is_rejected(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->fakeChatReply('Thank you.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        $this->actingAs($student)->post(route('chat.messages.store', $conversation), [
            'content' => 'Spoken words here.',
            'is_voice' => true,
            'voice_audio' => UploadedFile::fake()->create('voice.txt', 10, 'text/plain'),
        ])->assertSessionHasErrors('voice_audio');
    }
}
