<?php

namespace App\Services\Chat;

use App\Jobs\AnalyzeConversation;
use App\Jobs\SendChatAnalysisReport;
use App\Models\ChatAnalysis;
use App\Models\Conversation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Decides that a conversation is over and gets it reported.
 *
 * Three different things can end a chat, and they all end up here so the
 * "close, then analyse and email" rule is written once:
 *
 *  - the student presses "End chat";
 *  - the browser's idle timer fires after the configured quiet period;
 *  - the browser reports that the tab was closed, via `sendBeacon`;
 *  - the scheduled sweep finds a thread that went quiet without the browser
 *    managing to tell us.
 */
class ConversationIdleMonitor
{
    public function __construct(private readonly ConversationAnalyzer $analyzer) {}

    public function idleTimeoutMinutes(): int
    {
        return max(1, (int) config('sentimeter.chat.idle_timeout_minutes'));
    }

    /**
     * Close a conversation and queue its analysis.
     */
    public function report(Conversation $conversation, string $trigger): void
    {
        // A chat can be reported four different ways in a row: the button, the
        // browser timer, the unload beacon, and the scheduled sweep. The first
        // one wins, and the rest are no-ops.
        if ($conversation->analyzed_at !== null) {
            return;
        }

        $conversation->close($trigger);

        AnalyzeConversation::dispatch($conversation);
    }

    /**
     * Close a conversation, analyse it and email the report straight away.
     *
     * Used while the student is still on the page (the End chat button and the
     * browser's idle timer), so the result can be shown live and nothing
     * depends on a queue worker being up. If the gateway or the mail server
     * fails part-way, the remaining work falls back to the queue so the
     * report is retried rather than lost.
     */
    public function reportNow(Conversation $conversation, string $trigger): ?ChatAnalysis
    {
        if ($conversation->analyzed_at !== null) {
            return $conversation->latestAnalysis;
        }

        $conversation->close($trigger);

        try {
            $analysis = $this->analyzer->analyze($conversation);
        } catch (Throwable $exception) {
            Log::warning('Live chat analysis failed; queued instead.', [
                'conversation_id' => $conversation->getKey(),
                'reason' => $exception->getMessage(),
            ]);

            AnalyzeConversation::dispatch($conversation);

            return null;
        }

        try {
            // Run in this request, independent of the queue driver.
            app()->call([new SendChatAnalysisReport($analysis), 'handle']);
        } catch (Throwable $exception) {
            Log::warning('Live chat report email failed; queued for retry.', [
                'analysis_id' => $analysis->getKey(),
                'reason' => $exception->getMessage(),
            ]);

            SendChatAnalysisReport::dispatch($analysis);
        }

        return $analysis->refresh();
    }

    /**
     * Report a batch of quiet conversations, used by the scheduled sweep.
     *
     * @param  Collection<int, int>  $conversationIds
     */
    public function reportIdleConversations(Collection $conversationIds): void
    {
        Conversation::query()
            ->whereKey($conversationIds)
            ->get()
            ->each(fn (Conversation $conversation) => $this->report(
                $conversation,
                Conversation::TRIGGER_SCHEDULED,
            ));
    }
}
