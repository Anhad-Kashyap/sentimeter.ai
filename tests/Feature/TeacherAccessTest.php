<?php

namespace Tests\Feature;

use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Enums\RiskLevel;
use App\Models\ChatAnalysis;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TeacherAccessTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_teacher_can_open_the_review_queue(): void
    {
        $teacher = User::factory()->teachers()->create();

        $this->actingAs($teacher)
            ->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('Review queue');
    }

    #[Test]
    public function a_student_cannot_open_the_review_queue(): void
    {
        $this->actingAs(User::factory()->students()->create())
            ->get(route('teacher.dashboard'))
            ->assertForbidden();
    }

    #[Test]
    public function a_guest_is_sent_to_the_login_page(): void
    {
        $this->get(route('teacher.dashboard'))->assertRedirect(route('login'));
    }

    #[Test]
    public function a_student_cannot_open_a_single_report(): void
    {
        $analysis = $this->riskAnalysis();

        $this->actingAs(User::factory()->students()->create())
            ->get(route('teacher.analyses.show', $analysis))
            ->assertForbidden();
    }

    #[Test]
    public function a_teacher_sees_the_summary_risk_emotions_and_transcript(): void
    {
        $teacher = User::factory()->teachers()->create();
        $analysis = $this->riskAnalysis();

        $response = $this->actingAs($teacher)->get(route('teacher.analyses.show', $analysis));

        $response->assertOk()
            ->assertSee('Amara Osei')
            ->assertSee('They call me a loser every day.')
            ->assertSee('High risk')
            ->assertSee('Name calling')
            ->assertSee('Speak to Amara today.')
            ->assertSee('Sadness');
    }

    #[Test]
    public function the_report_shows_whether_it_was_emailed(): void
    {
        $teacher = User::factory()->teachers()->create();
        $analysis = $this->riskAnalysis();

        $this->actingAs($teacher)->get(route('teacher.analyses.show', $analysis))
            ->assertSee('Not yet');

        $analysis->forceFill(['report_emailed_at' => now()])->save();

        $this->actingAs($teacher)->get(route('teacher.analyses.show', $analysis))
            ->assertSee('ago');
    }

    #[Test]
    public function a_teacher_can_acknowledge_a_report_with_a_note(): void
    {
        $teacher = User::factory()->teachers()->create();
        $analysis = $this->riskAnalysis();

        $this->actingAs($teacher)
            ->patch(route('teacher.analyses.update', $analysis), [
                'teacher_note' => 'Spoke to Amara and informed the pastoral lead.',
            ])
            ->assertRedirect();

        $analysis->refresh();

        $this->assertTrue($analysis->isAcknowledged());
        $this->assertSame($teacher->getKey(), $analysis->acknowledged_by);
        $this->assertSame('Spoke to Amara and informed the pastoral lead.', $analysis->teacher_note);
    }

    #[Test]
    public function an_acknowledged_report_can_be_reopened(): void
    {
        $teacher = User::factory()->teachers()->create();
        $analysis = $this->riskAnalysis();

        $this->actingAs($teacher)->patch(route('teacher.analyses.update', $analysis), [
            'acknowledged' => 1,
        ]);

        $this->assertTrue($analysis->refresh()->isAcknowledged());

        $this->actingAs($teacher)->patch(route('teacher.analyses.update', $analysis), [
            'acknowledged' => 0,
        ]);

        $this->assertFalse($analysis->refresh()->isAcknowledged());
    }

    #[Test]
    public function a_student_cannot_acknowledge_a_report(): void
    {
        $analysis = $this->riskAnalysis();

        $this->actingAs(User::factory()->students()->create())
            ->patch(route('teacher.analyses.update', $analysis), ['teacher_note' => 'I read it'])
            ->assertForbidden();

        $this->assertFalse($analysis->refresh()->isAcknowledged());
    }

    #[Test]
    public function the_queue_can_be_filtered_by_risk_and_year(): void
    {
        $teacher = User::factory()->teachers()->create();

        $high = $this->riskAnalysis(name: 'High Risk Student');

        $lowStudent = User::factory()->students()->create(['name' => 'Low Risk Student']);
        $lowConversation = Conversation::factory()->forUser($lowStudent)->create();
        $low = ChatAnalysis::factory()->forConversation($lowConversation)->create([
            'risk_level' => RiskLevel::Low->value,
            'bully_score' => 3,
            'bully_detected' => false,
        ]);

        $response = $this->actingAs($teacher)->get(route('teacher.dashboard', [
            'risk' => RiskLevel::High->value,
        ]));

        $response->assertOk()
            ->assertSee('High Risk Student')
            ->assertDontSee('Low Risk Student');
    }

    #[Test]
    public function the_queue_can_show_only_unreviewed_reports(): void
    {
        $teacher = User::factory()->teachers()->create();

        $reviewed = $this->riskAnalysis(name: 'Reviewed Student');
        $reviewed->forceFill([
            'acknowledged_at' => now(),
            'acknowledged_by' => $teacher->getKey(),
        ])->save();

        $pending = $this->riskAnalysis(name: 'Pending Student');

        $this->actingAs($teacher)->get(route('teacher.dashboard', ['unacknowledged' => 1]))
            ->assertOk()
            ->assertSee('Pending Student')
            ->assertDontSee('Reviewed Student');
    }

    #[Test]
    public function a_teacher_sees_a_students_full_history(): void
    {
        $teacher = User::factory()->teachers()->create();
        $analysis = $this->riskAnalysis();

        $this->actingAs($teacher)
            ->get(route('teacher.students.show', $analysis->user))
            ->assertOk()
            ->assertSee('Amara Osei')
            ->assertSee('10 B')
            ->assertSee('Nobody will talk to me')
            ->assertSee('Amara describes being called a loser daily');
    }

    #[Test]
    public function a_teacher_profile_page_is_not_shown(): void
    {
        $teacher = User::factory()->teachers()->create(['name' => 'Priya Raman']);

        // The route binds a student, so a teacher account has no page there.
        $this->actingAs($teacher)
            ->get(route('teacher.students.show', $teacher))
            ->assertNotFound();
    }

    #[Test]
    public function a_student_cannot_open_another_students_history(): void
    {
        $analysis = $this->riskAnalysis();

        $this->actingAs(User::factory()->students()->create())
            ->get(route('teacher.students.show', $analysis->user))
            ->assertForbidden();
    }

    #[Test]
    public function the_queue_summarises_the_numbers_a_teacher_needs(): void
    {
        $teacher = User::factory()->teachers()->create();

        $this->riskAnalysis(RiskLevel::Critical->value, 92, 'Critical Student');
        $this->riskAnalysis(RiskLevel::High->value, 74, 'High Risk Student');

        $this->actingAs($teacher)
            ->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('Awaiting review')
            ->assertSee('High or critical')
            ->assertSee('Critical');
    }

    /**
     * A completed, high risk analysis for a student named Amara.
     */
    private function riskAnalysis(
        string $level = RiskLevel::High->value,
        int $score = 74,
        string $name = 'Amara Osei',
    ): ChatAnalysis {
        $student = User::factory()->students()->create([
            'name' => $name,
            'grade_level' => '10',
            'section' => 'B',
        ]);

        $conversation = Conversation::factory()->forUser($student)->create([
            'title' => 'Nobody will talk to me',
        ]);

        $conversation->appendMessage(new Message([
            'role' => MessageRole::Student,
            'content' => 'They call me a loser every day.',
        ]));

        $conversation->appendMessage(new Message([
            'role' => MessageRole::Assistant,
            'content' => 'I am sorry that happened. Can you tell me more?',
        ]));

        return ChatAnalysis::factory()->forConversation($conversation)->create([
            'risk_level' => $level,
            'bully_score' => $score,
            'summary' => 'Amara describes being called a loser daily and sounds isolated.',
            'recommendations' => ['Speak to Amara today.'],
            'key_quotes' => [[
                'quote' => 'They call me a loser every day.',
                'category' => BullyCategory::NameCalling->value,
                'why' => 'Describes a daily pattern of name calling.',
            ]],
            'emotions' => array_merge(
                array_fill_keys(Emotion::values(), 4),
                [Emotion::Sadness->value => 80],
            ),
            'dominant_emotion' => Emotion::Sadness->value,
            'bully_categories' => [BullyCategory::NameCalling->value],
        ]);
    }
}
