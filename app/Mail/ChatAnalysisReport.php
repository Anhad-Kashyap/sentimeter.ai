<?php

namespace App\Mail;

use App\Enums\RiskLevel;
use App\Models\ChatAnalysis;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/**
 * The emotion and bullying report for a finished chat.
 *
 * A custom HTML and text pair is used rather than a markdown mailable because
 * this report carries an emotion breakdown and a risk badge that a markdown
 * theme would flatten, and because teachers read it on phones between lessons.
 *
 * Queued so an analysis never waits on an SMTP connection, and so a slow mail
 * server cannot delay a student's chat.
 */
class ChatAnalysisReport extends Mailable
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60, 300];

    /**
     * The teacher alert, or the student's own summary.
     */
    public const AUDIENCE_TEACHERS = 'teachers';

    public const AUDIENCE_STUDENT = 'student';

    /**
     * @param  string  $audience  One of the `AUDIENCE_*` constants.
     */
    public function __construct(
        public ChatAnalysis $analysis,
        public User $student,
        public string $audience = self::AUDIENCE_TEACHERS,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->reportSubject(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.chat-analysis-report',
            text: 'mail.chat-analysis-report-text',
            with: [
                'analysis' => $this->analysis,
                'student' => $this->student,
                'audience' => $this->audience,
                'isStaffAudience' => $this->audience === self::AUDIENCE_TEACHERS,
                'conversationUrl' => route('teacher.analyses.show', $this->analysis),
                'emotions' => $this->analysis->rankedEmotions()
                    ->filter(fn (array $entry): bool => $entry['score'] > 0)
                    ->values(),
                'categories' => $this->analysis->bullyCategoryList(),
                'quotes' => collect($this->analysis->key_quotes ?? [])->filter(),
                'recommendations' => $this->analysis->recommendationList(),
                'transcript' => $this->fullTranscript(),
                'appName' => config('centimiter.name'),
            ],
        );
    }

    /**
     * @return array<int, mixed>
     */
    public function attachments(): array
    {
        return [];
    }

    public function isStaffAudience(): bool
    {
        return $this->audience === self::AUDIENCE_TEACHERS;
    }

    /**
     * Every message in the chat, oldest first, so the emailed report carries
     * the whole conversation — not a truncated window.
     *
     * @return Collection<int, Message>
     */
    public function fullTranscript(): Collection
    {
        $conversation = $this->analysis->conversation;

        if (! $conversation instanceof Conversation) {
            return collect();
        }

        return $conversation->messages()->oldest('id')->get();
    }

    /**
     * Teachers are told the risk plainly; the student is not, because a number
     * labelled "bully score" is not useful to a teenager and reads like a
     * verdict rather than support.
     *
     * Named `reportSubject` because `Mailable::subject()` is a setter and
     * `buildSubject()` is already taken by the framework.
     */
    private function reportSubject(): string
    {
        $risk = $this->analysis->risk_level;

        if (! $this->isStaffAudience()) {
            return 'A summary of your chat with '.config('centimiter.name');
        }

        if ($risk === RiskLevel::Critical) {
            return "[{$risk->label()}] Chat review needed for {$this->student->name}";
        }

        return "Chat report for {$this->student->name}: "
            ."{$this->analysis->dominant_emotion->label()} ({$risk->label()} risk)";
    }
}
