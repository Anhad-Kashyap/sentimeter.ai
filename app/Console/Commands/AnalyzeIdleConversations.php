<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Services\Chat\ConversationIdleMonitor;
use Illuminate\Console\Command;

/**
 * Server-side safety net for the idle report.
 *
 * The browser fires its own idle timer and reports when a tab closes, but a
 * student can close a laptop, lose signal, or simply walk away. This sweep
 * catches every conversation that has been silent longer than the configured
 * timeout regardless of what the browser managed to send.
 */
class AnalyzeIdleConversations extends Command
{
    /**
     * @var string
     */
    protected $signature = 'chats:analyze-idle
                            {--minutes= : Override the configured idle timeout}
                            {--limit=100 : Maximum conversations to dispatch in one run}';

    /**
     * @var string
     */
    protected $description = 'Analyse and report conversations that have gone quiet for too long';

    public function handle(ConversationIdleMonitor $monitor): int
    {
        $cutoff = now()->subMinutes($monitor->idleTimeoutMinutes());

        $conversationIds = Conversation::query()
            ->active()
            ->idleSince($cutoff)
            ->whereNotNull('last_message_at')
            ->orderBy('last_message_at')
            ->limit((int) $this->option('limit'))
            ->pluck('id');

        if ($conversationIds->isEmpty()) {
            $this->components->info('No conversations have gone quiet.');

            return self::SUCCESS;
        }

        $monitor->reportIdleConversations($conversationIds);

        $this->components->info(
            "Reported {$conversationIds->count()} quiet conversation(s) older than {$monitor->idleTimeoutMinutes()} minute(s).",
        );

        return self::SUCCESS;
    }
}
