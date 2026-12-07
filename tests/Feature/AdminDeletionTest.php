<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminDeletionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function an_admin_can_delete_a_student_and_all_their_content(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admins()->create();
        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();
        Message::factory()->for($conversation, 'conversation')->voice()->create([
            'voice_audio_path' => UploadedFile::fake()->create('voice.webm', 10, 'audio/webm')
                ->store("voice-messages/{$conversation->getKey()}", 'local'),
            'voice_audio_mime' => 'audio/webm',
            'voice_audio_size' => 1024,
        ]);

        $audioPath = $conversation->messages()->sole()->voice_audio_path;

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $student))
            ->assertRedirect(route('teacher.dashboard'));

        $this->assertDatabaseMissing('users', ['id' => $student->getKey()]);
        $this->assertDatabaseMissing('conversations', ['id' => $conversation->getKey()]);
        $this->assertDatabaseCount('messages', 0);
        Storage::disk('local')->assertMissing($audioPath);
    }

    #[Test]
    public function an_admin_can_delete_a_single_conversation(): void
    {
        $admin = User::factory()->admins()->create();
        $conversation = Conversation::factory()->create();
        Message::factory()->for($conversation, 'conversation')->create();

        $this->actingAs($admin)
            ->delete(route('admin.conversations.destroy', $conversation))
            ->assertRedirect(route('teacher.dashboard'));

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->getKey()]);
        $this->assertDatabaseCount('messages', 0);
    }

    #[Test]
    public function teachers_and_students_cannot_delete(): void
    {
        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->actingAs(User::factory()->teachers()->create())
            ->delete(route('admin.users.destroy', $student))
            ->assertForbidden();

        $this->actingAs(User::factory()->students()->create())
            ->delete(route('admin.conversations.destroy', $conversation))
            ->assertForbidden();

        $this->assertDatabaseCount('users', 3);
    }

    #[Test]
    public function an_admin_cannot_delete_themselves_or_another_admin(): void
    {
        $admin = User::factory()->admins()->create();
        $otherAdmin = User::factory()->admins()->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertStatus(422);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $otherAdmin))
            ->assertStatus(422);
    }

    #[Test]
    public function the_home_page_no_longer_shows_the_removed_bullets(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringNotContainsString('Soft, human conversation', $html);
        $this->assertStringNotContainsString('Trusted adult loop', $html);
        $this->assertStringContainsString('Private by design', $html);
    }
}
