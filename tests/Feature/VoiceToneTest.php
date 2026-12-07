<?php

namespace Tests\Feature;

use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Chat\ConversationAnalyzer;
use App\Services\Chat\VoiceToneAnalyzer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\FakeAiGateway;
use Tests\TestCase;

class VoiceToneTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Quiet, slow, flat speech with long pauses.
     *
     * @var array<string, float|int>
     */
    private const SAD_VOICE = [
        'duration_seconds' => 12,
        'speech_ratio' => 0.35,
        'pause_count' => 4,
        'loudness' => 0.38,
        'loudness_variability' => 0.05,
        'pitch_hz' => 180,
        'pitch_variability' => 0.05,
    ];

    /**
     * Loud, fast speech with bursts of volume.
     *
     * @var array<string, float|int>
     */
    private const ANGRY_VOICE = [
        'duration_seconds' => 4,
        'speech_ratio' => 0.9,
        'pause_count' => 0,
        'loudness' => 0.86,
        'loudness_variability' => 0.3,
        'pitch_hz' => 220,
        'pitch_variability' => 0.2,
    ];

    #[Test]
    public function a_quiet_slow_flat_voice_reads_as_sad(): void
    {
        $tone = (new VoiceToneAnalyzer)->analyze(self::SAD_VOICE, 'I am fine I guess', Emotion::Neutral);

        $this->assertSame(Emotion::Sadness, $tone->emotion);
        $this->assertGreaterThanOrEqual(60, $tone->score);
        $this->assertContains('quiet voice', $tone->cues);
        $this->assertContains('long pauses and hesitation', $tone->cues);
    }

    #[Test]
    public function a_loud_fast_voice_reads_as_angry(): void
    {
        $tone = (new VoiceToneAnalyzer)->analyze(
            self::ANGRY_VOICE,
            'they keep taking my stuff and I am so done with all of them',
            Emotion::Anger,
        );

        $this->assertSame(Emotion::Anger, $tone->emotion);
        $this->assertContains('raised, loud voice', $tone->cues);
    }

    #[Test]
    public function the_words_refine_the_label_within_the_same_family(): void
    {
        $tone = (new VoiceToneAnalyzer)->analyze(self::SAD_VOICE, 'nobody ever talks to me', Emotion::Loneliness);

        $this->assertSame(Emotion::Loneliness, $tone->emotion);
    }

    #[Test]
    public function an_ordinary_voice_reads_as_neutral(): void
    {
        $tone = (new VoiceToneAnalyzer)->analyze([
            'duration_seconds' => 5,
            'speech_ratio' => 0.8,
            'pause_count' => 0,
            'loudness' => 0.62,
            'loudness_variability' => 0.1,
            'pitch_hz' => 190,
            'pitch_variability' => 0.18,
        ], 'school was okay today we had maths and then lunch', Emotion::Neutral);

        $this->assertSame(Emotion::Neutral, $tone->emotion);
    }

    #[Test]
    public function a_recording_that_is_too_short_has_no_tone(): void
    {
        $this->assertNull((new VoiceToneAnalyzer)->analyze(['duration_seconds' => 0.4], 'hi', Emotion::Neutral));
    }

    #[Test]
    public function a_spoken_turn_without_audio_stores_its_voice_tone(): void
    {
        Queue::fake();
        $this->fakeChatReply('That sounds hard.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload(['emotion' => 'neutral']));

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'I am fine I guess',
                'is_voice' => true,
                'voice_confidence' => 0.8,
                'voice_features' => self::SAD_VOICE + ['unexpected' => 5],
            ])
            ->assertOk()
            ->assertJsonPath('student_message.is_voice', true)
            ->assertJsonPath('student_message.voice_tone.value', 'sadness');

        $message = $conversation->messages()->authoredByStudent()->sole();

        $this->assertSame(Emotion::Sadness, $message->voice_emotion);
        $this->assertArrayNotHasKey('unexpected', $message->voice_features);
    }

    #[Test]
    public function a_spoken_turn_with_audio_accepts_features_as_json(): void
    {
        Queue::fake();
        Storage::fake('local');
        $this->fakeChatReply('I hear you.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload(['emotion' => 'anger']));

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->actingAs($student)
            ->post(route('chat.messages.store', $conversation), [
                'content' => 'they keep taking my stuff and I am so done with all of them',
                'is_voice' => '1',
                'voice_features' => json_encode(self::ANGRY_VOICE),
                'voice_audio' => UploadedFile::fake()->create('voice.webm', 20, 'audio/webm'),
            ])
            ->assertOk()
            ->assertJsonPath('student_message.voice_tone.value', 'anger');
    }

    #[Test]
    public function a_typed_turn_has_no_voice_tone(): void
    {
        Queue::fake();
        $this->fakeChatReply('Okay.');
        $this->fakeStructuredReply(FakeAiGateway::emotionPayload());

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), [
                'content' => 'Typed message',
                'voice_features' => self::SAD_VOICE,
            ])
            ->assertOk()
            ->assertJsonPath('student_message.voice_tone', null);
    }

    #[Test]
    public function the_chat_analysis_is_told_how_the_student_sounded(): void
    {
        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $conversation->appendMessage(new Message([
            'role' => MessageRole::Student,
            'content' => 'I am fine I guess',
            'is_voice' => true,
            'voice_confidence' => 0.9,
            'voice_emotion' => Emotion::Sadness,
            'voice_emotion_score' => 75,
            'voice_cues' => ['quiet voice', 'slow speech'],
        ]));

        $this->fakeStructuredReply(FakeAiGateway::analysisPayload([
            'emotions' => array_fill_keys(Emotion::values(), 0),
        ]));

        $analysis = app(ConversationAnalyzer::class)->analyze($conversation);

        $this->assertStringContainsString('voice tone: sounded Sadness (75/100) — quiet voice, slow speech', $this->gateway->lastPrompt());
        $this->assertGreaterThan(0, $analysis->emotions['sadness']);
    }

    #[Test]
    public function teachers_see_the_voice_tone_in_the_report(): void
    {
        $teacher = User::factory()->teachers()->create();
        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $conversation->appendMessage(new Message([
            'role' => MessageRole::Student,
            'content' => 'I am fine I guess',
            'is_voice' => true,
            'voice_emotion' => Emotion::Sadness,
            'voice_emotion_score' => 75,
            'voice_cues' => ['quiet voice'],
        ]));

        $this->fakeStructuredReply(FakeAiGateway::analysisPayload());
        $analysis = app(ConversationAnalyzer::class)->analyze($conversation);

        $this->actingAs($teacher)
            ->get(route('teacher.analyses.show', $analysis))
            ->assertOk()
            ->assertSee('How they sounded')
            ->assertSee('Voice tone:');
    }
}
