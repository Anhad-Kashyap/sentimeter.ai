<?php

namespace Tests\Unit;

use App\Enums\RiskLevel;
use App\Models\ChatAnalysis;
use App\Models\User;
use App\Services\Chat\ReportRecipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Who receives a report: the chatter's own inbox when they are a teacher,
 * otherwise the parent's second email (guardian_email) when they are a
 * student. No blast to every teacher account.
 */
class ReportRecipientsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_teacher_chat_goes_to_that_teacher_only(): void
    {
        $teacher = User::factory()->teachers()->create(['email' => 'priya@school.test']);
        User::factory()->teachers()->create(['email' => 'tom@school.test']);

        $recipients = $this->recipients()->for($this->analysisFor($teacher, RiskLevel::Low));

        $this->assertContains('priya@school.test', $recipients);
        $this->assertNotContains('tom@school.test', $recipients);
        $this->assertCount(1, $recipients);
    }

    #[Test]
    public function a_student_chat_goes_to_the_parent_second_email_only(): void
    {
        $student = User::factory()->students()->create([
            'email' => 'amara@school.test',
            'guardian_email' => 'guardian@school.test',
        ]);
        User::factory()->teachers()->create(['email' => 'priya@school.test']);

        $recipients = $this->recipients()->for($this->analysisFor($student, RiskLevel::Low));

        $this->assertContains('guardian@school.test', $recipients);
        $this->assertNotContains('amara@school.test', $recipients);
        $this->assertNotContains('priya@school.test', $recipients);
        $this->assertCount(1, $recipients);
    }

    #[Test]
    public function a_student_without_a_guardian_falls_back_to_their_own_email(): void
    {
        $student = User::factory()->students()->create([
            'email' => 'amara@school.test',
            'guardian_email' => null,
        ]);

        $recipients = $this->recipients()->for($this->analysisFor($student, RiskLevel::Low));

        $this->assertSame(['amara@school.test'], $recipients);
    }

    #[Test]
    public function other_teachers_never_receive_a_student_report(): void
    {
        $student = User::factory()->students()->create([
            'school_name' => 'Riverside High School',
            'guardian_email' => 'guardian@school.test',
        ]);
        User::factory()->teachers()->create([
            'email' => 'priya@school.test',
            'school_name' => 'Riverside High School',
        ]);
        User::factory()->teachers()->create([
            'email' => 'stranger@other.test',
            'school_name' => 'Other Academy',
        ]);

        $recipients = $this->recipients()->for($this->analysisFor($student, RiskLevel::High));

        $this->assertSame(['guardian@school.test'], $recipients);
    }

    #[Test]
    public function the_teacher_channel_can_be_switched_off(): void
    {
        config()->set('sentimeter.report.to_teachers', false);

        $teacher = User::factory()->teachers()->create(['email' => 'priya@school.test']);

        $this->assertSame([], $this->recipients()->for($this->analysisFor($teacher, RiskLevel::High)));
    }

    #[Test]
    public function the_student_parent_channel_can_be_switched_off(): void
    {
        config()->set('sentimeter.report.to_student', false);

        $student = User::factory()->students()->create(['guardian_email' => 'guardian@school.test']);

        $this->assertSame([], $this->recipients()->for($this->analysisFor($student, RiskLevel::High)));
    }

    #[Test]
    public function calm_reports_can_be_suppressed_when_high_risk_only_is_on(): void
    {
        config()->set('sentimeter.report.teachers_high_risk_only', true);

        $student = User::factory()->students()->create(['guardian_email' => 'guardian@school.test']);
        $teacher = User::factory()->teachers()->create(['email' => 'priya@school.test']);

        $recipients = $this->recipients();

        $this->assertSame([], $recipients->for($this->analysisFor($student, RiskLevel::Low)));
        $this->assertSame([], $recipients->for($this->analysisFor($teacher, RiskLevel::Low)));
        $this->assertContains('guardian@school.test', $recipients->for($this->analysisFor($student, RiskLevel::High)));
        $this->assertContains('priya@school.test', $recipients->for($this->analysisFor($teacher, RiskLevel::High)));
    }

    #[Test]
    public function a_moderate_report_still_counts_as_needing_a_human(): void
    {
        config()->set('sentimeter.report.teachers_high_risk_only', true);

        $student = User::factory()->students()->create(['guardian_email' => 'guardian@school.test']);

        $this->assertContains(
            'guardian@school.test',
            $this->recipients()->for($this->analysisFor($student, RiskLevel::Moderate)),
        );
    }

    #[Test]
    public function the_list_has_no_duplicates(): void
    {
        $student = User::factory()->students()->create([
            'email' => 'amara@school.test',
            'guardian_email' => 'amara@school.test',
        ]);

        $recipients = $this->recipients()->for($this->analysisFor($student, RiskLevel::Low));

        $this->assertSame($recipients, array_values(array_unique($recipients)));
        $this->assertCount(1, $recipients);
    }

    #[Test]
    public function nobody_is_told_when_every_channel_is_switched_off(): void
    {
        config()->set('sentimeter.report.to_student', false);
        config()->set('sentimeter.report.to_teachers', false);

        $student = User::factory()->students()->create(['guardian_email' => 'guardian@school.test']);
        $teacher = User::factory()->teachers()->create();

        $this->assertSame([], $this->recipients()->for($this->analysisFor($student, RiskLevel::High)));
        $this->assertSame([], $this->recipients()->for($this->analysisFor($teacher, RiskLevel::High)));
    }

    private function recipients(): ReportRecipients
    {
        return new ReportRecipients;
    }

    private function analysisFor(User $user, RiskLevel $level): ChatAnalysis
    {
        return ChatAnalysis::factory()->create([
            'user_id' => $user->getKey(),
            'risk_level' => $level->value,
        ]);
    }
}
