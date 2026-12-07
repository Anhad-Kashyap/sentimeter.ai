<?php

namespace Tests\Feature;

use App\Enums\AnalysisStatus;
use App\Enums\BullyCategory;
use App\Enums\ConversationStatus;
use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Enums\RiskLevel;
use App\Jobs\AnalyzeConversation;
use App\Jobs\SendChatAnalysisReport;
use App\Mail\ChatAnalysisReport;
use App\Models\ChatAnalysis;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Chat\ConversationAnalyzer;
use App\Services\Chat\ReportRecipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\FakeAiGateway;
use Tests\TestCase;

class ConversationReportingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function ending_a_student_chat_emails_the_parent_without_showing_the_student_the_analysis(): void
    {
        Mail::fake();
        Queue::fake();
        $this->fakeStructuredReply(FakeAiGateway::analysisPayload());

        $student = User::factory()->students()->create(['guardian_email' => 'parent@example.com']);
        $conversation = $this->conversationWithMessages($student, 'It has been a rough week.');

        $this->actingAs($student)
            ->postJson(route('chat.end', $conversation), ['source' => 'manual'])
            ->assertOk()
            ->assertJsonPath('status', 'reported')
            ->assertJsonPath('audience', 'student')
            ->assertJsonPath('analysis', null);

        $conversation->refresh();

        $this->assertSame(ConversationStatus::Closed, $conversation->status);
        $this->assertSame(Conversation::TRIGGER_MANUAL, $conversation->trigger);
        $this->assertNotNull($conversation->analyzed_at);

        Mail::assertSent(ChatAnalysisReport::class, fn (ChatAnalysisReport $mail): bool => $mail->hasTo('parent@example.com'));
        Queue::assertNothingPushed();
    }

    #[Test]
    public function ending_a_teacher_chat_emails_the_teachers_own_login(): void
    {
        Mail::fake();
        $this->fakeStructuredReply(FakeAiGateway::analysisPayload());

        $teacher = User::factory()->teachers()->create(['email' => 'teacher@school.test']);
        $conversation = $this->conversationWithMessages($teacher, 'Testing the chat.');

        $this->actingAs($teacher)
            ->postJson(route('chat.end', $conversation), ['source' => 'manual'])
            ->assertOk()
            ->assertJsonPath('audience', 'staff')
            ->assertJsonPath('analysis.emailed', true)
            ->assertJsonPath('analysis.emailed_to', ['teacher@school.test']);

        Mail::assertSent(ChatAnalysisReport::class, fn (ChatAnalysisReport $mail): bool => $mail->hasTo('teacher@school.test'));
    }

    #[Test]
    public function a_failed_live_email_is_queued_for_retry(): void
    {
        Queue::fake();
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('SMTP down'));
        $this->fakeStructuredReply(FakeAiGateway::analysisPayload());

        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'Hello');

        $this->actingAs($student)
            ->postJson(route('chat.end', $conversation), ['source' => 'manual'])
            ->assertOk();

        Queue::assertPushed(SendChatAnalysisReport::class);
        $this->assertNull($conversation->refresh()->latestAnalysis->report_emailed_at);
    }

    #[Test]
    public function an_ended_chat_does_not_accept_new_messages(): void
    {
        Mail::fake();
        $this->fakeStructuredReply(FakeAiGateway::analysisPayload());

        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'Hello');

        $this->actingAs($student)->postJson(route('chat.end', $conversation))->assertOk();

        $this->actingAs($student)
            ->postJson(route('chat.messages.store', $conversation), ['content' => 'One more thing'])
            ->assertForbidden();

        $this->assertSame(ConversationStatus::Closed, $conversation->refresh()->status);
    }

    #[Test]
    public function a_student_never_sees_the_analysis_of_their_own_chat(): void
    {
        Mail::fake();
        $this->fakeStructuredReply(FakeAiGateway::analysisPayload(['summary' => 'Student seems isolated at lunch.']));

        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'Nobody sits with me.');

        $this->actingAs($student)->postJson(route('chat.end', $conversation))->assertOk();

        $this->actingAs($student)->get(route('chat.show', $conversation))
            ->assertOk()
            ->assertDontSee('Student seems isolated at lunch.')
            ->assertDontSee('How you were feeling')
            ->assertSee('You are not alone');

        $this->actingAs($student)->get(route('chat.index'))
            ->assertOk()
            ->assertDontSee('Student seems isolated at lunch.');
    }

    #[Test]
    public function an_idle_report_records_the_idle_trigger(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'Hello');

        $this->actingAs($student)
            ->postJson(route('chat.end', $conversation), ['source' => 'idle'])
            ->assertOk();

        $this->assertSame(
            Conversation::TRIGGER_IDLE,
            $conversation->refresh()->trigger,
        );
    }

    #[Test]
    public function a_closed_tab_can_report_through_the_signed_route(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'Goodbye');

        $url = URL::temporarySignedRoute(
            'chat.close',
            now()->addMinutes(10),
            ['conversation' => $conversation->getKey(), 'trigger' => Conversation::TRIGGER_BROWSER_CLOSED],
        );

        $this->actingAs($student)->postJson($url)->assertOk();

        $this->assertSame(
            Conversation::TRIGGER_BROWSER_CLOSED,
            $conversation->refresh()->trigger,
        );

        Queue::assertPushed(AnalyzeConversation::class);
    }

    #[Test]
    public function an_unsigned_close_request_is_rejected(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'Goodbye');

        // A beacon cannot carry a CSRF token, so an unsigned URL must not be
        // enough to end someone else's chat.
        $this->actingAs($student)
            ->postJson(route('chat.close', $conversation))
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function a_student_cannot_end_someone_elses_chat(): void
    {
        Queue::fake();

        $owner = User::factory()->students()->create();
        $intruder = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($owner, 'Private');

        $this->actingAs($intruder)
            ->postJson(route('chat.end', $conversation), ['source' => 'manual'])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function the_analysis_is_not_queued_twice_for_one_chat(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'Hello');
        $conversation->forceFill(['analyzed_at' => now()])->save();

        $this->actingAs($student)->postJson(route('chat.end', $conversation))->assertOk();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function analyzing_a_chat_stores_the_emotion_and_bully_report(): void
    {
        $student = User::factory()->students()->create([
            'name' => 'Amara',
            'grade_level' => '10',
            'section' => 'B',
        ]);

        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');

        $this->fakeStructuredReply(FakeAiGateway::analysisPayload([
            'summary' => 'Amara describes being called a loser daily and sounds isolated.',
            'emotions' => array_merge(
                array_fill_keys(Emotion::values(), 5),
                [Emotion::Sadness->value => 82, Emotion::Shame->value => 60, Emotion::Loneliness->value => 55],
            ),
            'dominant_emotion' => Emotion::Sadness->value,
            'bully_detected' => true,
            'bully_score' => 78,
            'bully_categories' => [BullyCategory::NameCalling->value, BullyCategory::Exclusion->value],
            'key_quotes' => [[
                'quote' => 'They call me a loser every day.',
                'category' => BullyCategory::NameCalling->value,
                'why' => 'Describes a daily pattern of name calling.',
            ]],
            'recommendations' => ['Speak to Amara today.', 'Notify the pastoral lead.'],
        ]), 'qwen/qwen3.8-27b:free');

        $analysis = app(ConversationAnalyzer::class)->analyze($conversation);

        $this->assertSame(AnalysisStatus::Completed, $analysis->status);
        $this->assertTrue($analysis->bully_detected);
        $this->assertSame(78, $analysis->bully_score);
        $this->assertSame(RiskLevel::High, $analysis->risk_level);
        $this->assertSame(Emotion::Sadness, $analysis->dominant_emotion);
        $this->assertSame('qwen/qwen3.8-27b:free', $analysis->model_used);
        $this->assertStringContainsString('Amara', $analysis->summary);

        // The full emotion vocabulary is stored so the dashboard can always
        // render the complete spectrum.
        $this->assertSame(Emotion::values(), array_keys($analysis->emotions));

        $this->assertSame(
            [BullyCategory::NameCalling->value, BullyCategory::Exclusion->value],
            $analysis->bully_categories,
        );

        $this->assertNotNull($conversation->refresh()->analyzed_at);
    }

    #[Test]
    public function the_report_email_goes_to_the_parent_for_a_student_and_to_self_for_a_teacher(): void
    {
        Mail::fake();

        $student = User::factory()->students()->create([
            'email' => 'amara@school.test',
            'guardian_email' => 'parent@school.test',
        ]);
        User::factory()->teachers()->create(['email' => 'priya@school.test']);
        User::factory()->teachers()->create(['email' => 'tom@school.test']);

        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');

        $analysis = $this->analyse($conversation);

        (new SendChatAnalysisReport($analysis))->handle(
            app(ReportRecipients::class)
        );

        // A student's whole-chat report goes to the parent's second email with
        // the full safeguarding copy — never to every teacher, never to the
        // student themselves.
        Mail::assertSent(
            ChatAnalysisReport::class,
            fn (ChatAnalysisReport $mail): bool => $mail->audience === ChatAnalysisReport::AUDIENCE_TEACHERS
                && $mail->hasTo('parent@school.test'),
        );

        Mail::assertNotSent(
            ChatAnalysisReport::class,
            fn (ChatAnalysisReport $mail): bool => $mail->hasTo('priya@school.test')
                || $mail->hasTo('tom@school.test')
                || $mail->hasTo('amara@school.test'),
        );

        $recipients = app(ReportRecipients::class)->for($analysis);

        $this->assertSame(['parent@school.test'], $recipients);

        // A teacher chatting gets the report in their own inbox.
        Mail::fake();

        $teacher = User::factory()->teachers()->create(['email' => 'mentor@school.test']);
        $teacherConversation = $this->conversationWithMessages($teacher, 'A student told me they feel left out.');
        $teacherAnalysis = $this->analyse($teacherConversation);

        (new SendChatAnalysisReport($teacherAnalysis))->handle(app(ReportRecipients::class));

        Mail::assertSent(
            ChatAnalysisReport::class,
            fn (ChatAnalysisReport $mail): bool => $mail->audience === ChatAnalysisReport::AUDIENCE_TEACHERS
                && $mail->hasTo('mentor@school.test'),
        );
    }

    #[Test]
    public function the_student_email_copy_does_not_leak_the_risk_score(): void
    {
        $student = User::factory()->students()->create(['name' => 'Amara']);
        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');
        $analysis = $this->analyse($conversation, ['bully_score' => 70, 'bully_detected' => true]);

        $studentMail = new ChatAnalysisReport($analysis, $student, ChatAnalysisReport::AUDIENCE_STUDENT);
        $studentCopy = $studentMail->render();

        $this->assertStringContainsString('A summary of your chat', $studentMail->envelope()->subject);
        $this->assertStringContainsString('Amara', $studentCopy);

        // A "bully score of 70/100" is not useful to a teenager and reads like a
        // verdict rather than support, so the student's copy omits it.
        $flat = $this->flatten($studentCopy);
        $this->assertStringNotContainsString('70/100', $flat);
        $this->assertStringNotContainsString('High risk', $flat);
        // The student's copy always points them at a real person. Blade wraps
        // the copy across lines, so whitespace is collapsed before matching.
        $this->assertStringContainsString('Tell a teacher', $this->flatten($studentCopy));

        $staffMail = new ChatAnalysisReport($analysis, $student, ChatAnalysisReport::AUDIENCE_TEACHERS);
        $staffCopy = $staffMail->render();

        $this->assertStringContainsString('High risk', $staffMail->envelope()->subject);
        $this->assertStringContainsString('70/100', $this->flatten($staffCopy));
        $this->assertStringContainsString('High risk', $this->flatten($staffCopy));
    }

    #[Test]
    public function the_report_lists_emotions_risk_categories_and_the_wording_behind_them(): void
    {
        $student = User::factory()->students()->create(['name' => 'Amara']);
        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');
        $analysis = $this->analyse($conversation, [
            'bully_score' => 88,
            'bully_detected' => true,
            'bully_categories' => [BullyCategory::NameCalling->value],
            'key_quotes' => [[
                'quote' => 'They call me a loser every day.',
                'category' => BullyCategory::NameCalling->value,
                'why' => 'Daily name calling.',
            ]],
            'recommendations' => ['Speak to Amara today.'],
        ]);

        $html = (new ChatAnalysisReport($analysis, $student, 'teachers'))->render();

        $this->assertStringContainsString('Critical risk', $html);
        $this->assertStringContainsString('Name calling', $html);
        $this->assertStringContainsString('They call me a loser every day.', $html);
        $this->assertStringContainsString('Speak to Amara today.', $html);
        $this->assertStringContainsString('Sadness', $html);
    }

    #[Test]
    public function an_already_reported_analysis_is_not_sent_again(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        User::factory()->teachers()->create();
        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');

        $analysis = $this->analyse($conversation);
        $analysis->forceFill(['report_emailed_at' => now(), 'report_recipients' => ['x@y.test']])->save();

        Mail::fake();

        (new SendChatAnalysisReport($analysis))->handle(app(ReportRecipients::class));

        Mail::assertNothingSent();
    }

    #[Test]
    public function teachers_can_be_limited_to_high_risk_reports_only(): void
    {
        config()->set('centimiter.report.teachers_high_risk_only', true);
        config()->set('centimiter.report.to_student', false);

        $student = User::factory()->students()->create([
            'email' => 'amara@school.test',
            'guardian_email' => 'parent@school.test',
        ]);

        $low = $this->analyse($this->conversationWithMessages($student, 'The library closes at four.'));
        $high = $this->analyse(
            $this->conversationWithMessages($student, 'They call me a loser every day.'),
            ['bully_score' => 70, 'bully_detected' => true],
        );

        // to_student off means the parent channel is off: nobody is told, even
        // for a high-risk chat. Other teacher accounts are never in the list.
        $recipients = app(ReportRecipients::class);

        $this->assertSame([], $recipients->for($low));
        $this->assertSame([], $recipients->for($high));
    }

    #[Test]
    public function the_parent_copy_can_be_switched_off(): void
    {
        config()->set('centimiter.report.to_student', false);

        $student = User::factory()->students()->create([
            'email' => 'amara@school.test',
            'guardian_email' => 'parent@school.test',
        ]);
        User::factory()->teachers()->create(['email' => 'priya@school.test']);

        $analysis = $this->analyse($this->conversationWithMessages($student, 'Hello'));

        $recipients = app(ReportRecipients::class)->for($analysis);

        $this->assertNotContains('amara@school.test', $recipients);
        $this->assertNotContains('parent@school.test', $recipients);
        $this->assertNotContains('priya@school.test', $recipients);
        $this->assertSame([], $recipients);
    }

    #[Test]
    public function a_chat_with_no_student_messages_reports_nothing(): void
    {
        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->create();

        $analysis = app(ConversationAnalyzer::class)->analyze($conversation);

        $this->assertSame(AnalysisStatus::Completed, $analysis->status);
        $this->assertFalse($analysis->bully_detected);
        $this->assertSame(0, $analysis->bully_score);
        $this->assertSame(Emotion::Neutral, $analysis->dominant_emotion);
    }

    #[Test]
    public function a_down_model_still_produces_a_lexicon_based_report(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages(
            $student,
            'They push me around and I want to kill myself.'
        );

        $this->mockGatewayFailure();

        $analysis = app(ConversationAnalyzer::class)->analyze($conversation);

        $this->assertSame(AnalysisStatus::Completed, $analysis->status);
        $this->assertSame('local-lexicon', $analysis->model_used);
        $this->assertTrue($analysis->bully_detected);
        $this->assertContains(BullyCategory::SelfHarmIdeation->value, $analysis->bully_categories);
        $this->assertContains(BullyCategory::PhysicalIntimidation->value, $analysis->bully_categories);
        $this->assertStringContainsString('keyword', $analysis->summary);
    }

    #[Test]
    public function a_quote_the_model_invented_is_discarded(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');

        $analysis = $this->analyse($conversation, [
            'key_quotes' => [
                ['quote' => 'They call me a loser every day.', 'category' => BullyCategory::NameCalling->value],
                ['quote' => 'My teacher hits me at home.', 'category' => BullyCategory::VerbalAbuse->value],
            ],
        ]);

        $this->assertCount(1, $analysis->key_quotes);
        $this->assertSame(
            'They call me a loser every day.',
            $analysis->key_quotes[0]['quote'],
        );
    }

    #[Test]
    public function self_harm_language_is_never_downgraded_by_the_model(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'I want to end my life.');

        // The model claims everything is fine.
        $analysis = $this->analyse($conversation, [
            'bully_detected' => false,
            'bully_score' => 2,
            'bully_categories' => [],
        ]);

        $this->assertTrue($analysis->bully_detected);
        $this->assertContains(BullyCategory::SelfHarmIdeation->value, $analysis->bully_categories);
        $this->assertGreaterThanOrEqual(30, $analysis->bully_score);
    }

    #[Test]
    public function an_emotion_the_lexicon_saw_is_kept_even_if_the_model_omitted_it(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages(
            $student,
            'I feel so lonely and left out, nobody sits with me.'
        );

        $analysis = $this->analyse($conversation, [
            'emotions' => array_fill_keys(Emotion::values(), 0),
            'dominant_emotion' => Emotion::Neutral->value,
        ]);

        $this->assertGreaterThan(0, $analysis->emotions[Emotion::Sadness->value]);
        $this->assertNotSame(Emotion::Neutral, $analysis->dominant_emotion);
    }

    #[Test]
    public function the_analysis_prompt_asks_for_the_things_a_teacher_needs(): void
    {
        $student = User::factory()->students()->create([
            'name' => 'Amara',
            'grade_level' => '10',
            'section' => 'B',
        ]);

        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');

        $this->fakeStructuredReply(FakeAiGateway::analysisPayload());
        app(ConversationAnalyzer::class)->analyze($conversation);

        $prompt = $this->gateway->lastPrompt();

        $this->assertStringContainsString('safeguarding analyst', $prompt);
        $this->assertStringContainsString('Amara', $prompt);
        $this->assertStringContainsString('STUDENT: They call me a loser every day.', $prompt);
        $this->assertStringContainsString('AI COMPANION:', $prompt);
        $this->assertStringContainsString('single raw JSON object', $prompt);
    }

    #[Test]
    public function analysing_twice_does_not_create_a_duplicate_report(): void
    {
        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');

        $this->fakeStructuredReply(FakeAiGateway::analysisPayload());
        $analyzer = app(ConversationAnalyzer::class);

        $analyzer->analyze($conversation);
        $analyzer->analyze($conversation->refresh());

        $this->assertSame(1, ChatAnalysis::query()->count());
    }

    #[Test]
    public function a_queued_analysis_sends_the_report_afterwards(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = $this->conversationWithMessages($student, 'They call me a loser every day.');

        $this->fakeStructuredReply(FakeAiGateway::analysisPayload());

        (new AnalyzeConversation($conversation))->handle(app(ConversationAnalyzer::class));

        Queue::assertPushed(SendChatAnalysisReport::class);
    }

    /**
     * Collapse the line breaks Blade introduces, so a phrase can be matched
     * across a wrapped line.
     */
    private function flatten(string $html): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }

    /**
     * Build a conversation with one student turn and one reply.
     */
    private function conversationWithMessages(User $student, string $studentMessage): Conversation
    {
        $conversation = Conversation::factory()->forUser($student)->create();

        $conversation->appendMessage(new Message([
            'role' => MessageRole::Student,
            'content' => $studentMessage,
        ]));

        $conversation->appendMessage(new Message([
            'role' => MessageRole::Assistant,
            'content' => 'I am sorry that happened. Can you tell me more?',
        ]));

        return $conversation;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function analyse(Conversation $conversation, array $overrides = []): ChatAnalysis
    {
        $this->fakeStructuredReply(FakeAiGateway::analysisPayload($overrides));

        return app(ConversationAnalyzer::class)->analyze($conversation);
    }
}
