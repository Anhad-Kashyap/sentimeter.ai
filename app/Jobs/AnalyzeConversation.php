<?php

namespace App\Jobs;

use App\Enums\AnalysisStatus;
use App\Enums\Emotion;
use App\Models\Conversation;
use App\Services\Chat\ConversationAnalyzer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Produces the emotion and bullying report for one conversation.
 *
 * Unique per conversation because a chat can report itself several times in a
 * row: the student closes the tab, the idle timer fires, and the scheduled sweep
 * all reach the same conversation within seconds of each other.
 */
class AnalyzeConversation implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Only one analysis per conversation needs to be in flight.
     */
    public int $uniqueFor = 300;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [5, 30, 120];

    public int $timeout = 180;

    public function __construct(public readonly Conversation $conversation) {}

    public function handle(ConversationAnalyzer $analyzer): void
    {
        $analysis = $analyzer->analyze($this->conversation);

        SendChatAnalysisReport::dispatch($analysis);
    }

    public function uniqueId(): string
    {
        return (string) $this->conversation->getKey();
    }

    public function failed(?\Throwable $exception): void
    {
        $this->conversation->analyses()->updateOrCreate(
            ['conversation_id' => $this->conversation->getKey()],
            [
                'user_id' => $this->conversation->user_id,
                'status' => AnalysisStatus::Failed->value,
                'summary' => 'Automated analysis failed and needs to be reviewed by hand.',
                'emotions' => array_fill_keys(Emotion::values(), 0),
                'dominant_emotion' => Emotion::Neutral->value,
                'emotion_timeline' => [],
                'bully_categories' => [],
                'key_quotes' => [],
                'recommendations' => [],
                'analyzed_at' => now(),
            ],
        );
    }
}
