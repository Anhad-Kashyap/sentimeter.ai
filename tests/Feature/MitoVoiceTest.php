<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Chat\MitoVoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MitoVoiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_student_gets_human_voice_audio_for_a_reply(): void
    {
        Storage::fake('local');

        Http::fake([
            '*audio/speech*' => Http::response('fake-mp3-bytes', 200, ['Content-Type' => 'audio/mpeg']),
        ]);

        $student = User::factory()->students()->create();

        $this->actingAs($student)
            ->postJson(route('speech'), ['text' => 'Hey, I am Mito!'])
            ->assertOk()
            ->assertHeader('Content-Type', 'audio/mpeg');

        Http::assertSent(fn ($request) => $request->url() !== ''
            && str_ends_with((string) $request->url(), '/audio/speech')
            && $request['input'] === 'Hey, I am Mito!'
            && $request['voice'] === config('sentimeter.voice.default'));
    }

    #[Test]
    public function repeated_replies_are_served_from_cache_without_hitting_the_api(): void
    {
        Storage::fake('local');

        Http::fake([
            '*audio/speech*' => Http::response('fake-mp3-bytes', 200, ['Content-Type' => 'audio/mpeg']),
        ]);

        $student = User::factory()->students()->create();

        $this->actingAs($student)->postJson(route('speech'), ['text' => 'Take a deep breath.'])->assertOk();
        $this->actingAs($student)->postJson(route('speech'), ['text' => 'Take a deep breath.'])->assertOk();

        Http::assertSentCount(1);
    }

    #[Test]
    public function an_unknown_voice_falls_back_to_mito_default(): void
    {
        Storage::fake('local');

        Http::fake([
            '*audio/speech*' => Http::response('fake-mp3-bytes', 200, ['Content-Type' => 'audio/mpeg']),
        ]);

        $student = User::factory()->students()->create();

        $this->actingAs($student)
            ->postJson(route('speech'), ['text' => 'Hello there.', 'voice' => 'not-a-voice'])
            ->assertOk();

        Http::assertSent(fn ($request) => $request['voice'] === config('sentimeter.voice.default'));
    }

    #[Test]
    public function the_chat_falls_back_gracefully_when_the_voice_api_is_down(): void
    {
        Storage::fake('local');

        Http::fake([
            '*audio/speech*' => Http::response('nope', 500),
        ]);

        $student = User::factory()->students()->create();

        $this->actingAs($student)
            ->postJson(route('speech'), ['text' => 'Hello there.'])
            ->assertServiceUnavailable()
            ->assertJsonPath('error', 'Mito’s human voice is unavailable right now — try the browser voice instead.');
    }

    #[Test]
    public function the_human_voice_is_unavailable_without_an_api_key(): void
    {
        Storage::fake('local');
        config()->set('sentimeter.gateway.api_key', null);

        $student = User::factory()->students()->create();

        $this->actingAs($student)
            ->postJson(route('speech'), ['text' => 'Hello there.'])
            ->assertServiceUnavailable();

        $this->assertFalse(app(MitoVoice::class)->isAvailable());
    }

    #[Test]
    public function speech_text_is_required(): void
    {
        $student = User::factory()->students()->create();

        $this->actingAs($student)
            ->postJson(route('speech'), ['text' => ''])
            ->assertJsonValidationErrors('text');
    }

    #[Test]
    public function a_guest_cannot_use_mito_voice(): void
    {
        $this->postJson(route('speech'), ['text' => 'Hello there.'])->assertUnauthorized();
    }
}
