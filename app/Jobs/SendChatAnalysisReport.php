<?php

namespace App\Jobs;

use App\Enums\AnalysisStatus;
use App\Mail\ChatAnalysisReport;
use App\Models\ChatAnalysis;
use App\Models\User;
use App\Services\Chat\ReportRecipients;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails a completed analysis to the people entitled to see it.
 *
 * Split from {@see AnalyzeConversation} so a mail transport outage cannot lose
 * the analysis itself. Both the teacher alert and the student's own summary are
 * sent here, so a partial failure only affects one audience.
 */
class SendChatAnalysisReport implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    public function __construct(public readonly ChatAnalysis $analysis) {}

    public function handle(ReportRecipients $recipients): void
    {
        if ($this->analysis->status !== AnalysisStatus::Completed) {
            return;
        }

        if ($this->analysis->wasReported()) {
            return;
        }

        $student = $this->analysis->user;

        if ($student === null) {
            Log::warning('Skipping chat report because the student no longer exists.', [
                'analysis_id' => $this->analysis->getKey(),
            ]);

            return;
        }

        $addresses = $recipients->for($this->analysis);

        if ($addresses === []) {
            return;
        }

        $mailer = config('centimiter.report.mailer');

        foreach ($this->audienceAddresses($addresses) as $audience => $audienceAddresses) {
            Mail::mailer($mailer)->to($audienceAddresses)->send(
                new ChatAnalysisReport($this->analysis, $student, $audience),
            );
        }

        $this->analysis->forceFill([
            'report_emailed_at' => now(),
            'report_recipients' => $addresses,
        ])->save();

        $student->forceFill(['last_analysis_email_at' => now()])->save();
    }

    /**
     * Split the flat recipient list into the two audiences the mail renders for.
     *
     * Teachers and parents (the guardian second email) get the full
     * safeguarding version with risk score, categories and next steps. Only a
     * student receiving their own fallback copy gets the gentle wellbeing
     * summary without the score.
     *
     * @param  list<string>  $addresses
     * @return array<string, list<string>>
     */
    private function audienceAddresses(array $addresses): array
    {
        $teacherAddresses = User::query()
            ->teachers()
            ->whereIn('email', $addresses)
            ->orderBy('id')
            ->pluck('email')
            ->all();

        $guardianEmail = $this->analysis->user?->guardian_email;

        $audiences = [];

        $staffAddresses = $teacherAddresses;

        if ($guardianEmail !== null && in_array($guardianEmail, $addresses, true)) {
            $staffAddresses[] = $guardianEmail;
        }

        $staffAddresses = array_values(array_unique($staffAddresses));

        if ($staffAddresses !== []) {
            $audiences['teachers'] = $staffAddresses;
        }

        $personal = array_values(array_diff($addresses, $staffAddresses));

        if ($personal !== []) {
            $audiences['student'] = $personal;
        }

        return $audiences;
    }
}
