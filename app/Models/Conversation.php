<?php

namespace App\Models;

use App\Enums\ConversationStatus;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable([
    'user_id',
    'title',
    'status',
    'trigger',
    'message_count',
    'last_message_at',
    'idle_since',
    'closed_at',
    'analyzed_at',
])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /**
     * Why the thread stopped, which decides who hears about it. The browser
     * supplies the first three; the scheduled idle sweep supplies the last.
     */
    /**
     * Placeholder title; the first message a student sends replaces it.
     */
    public const DEFAULT_TITLE = 'New conversation';

    public const TRIGGER_MANUAL = 'manual';

    public const TRIGGER_BROWSER_CLOSED = 'browser_closed';

    public const TRIGGER_IDLE = 'idle';

    public const TRIGGER_SCHEDULED = 'scheduled';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(ChatAnalysis::class);
    }

    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(ChatAnalysis::class)->latestOfMany();
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'message_count' => 'integer',
            'last_message_at' => 'datetime',
            'idle_since' => 'datetime',
            'closed_at' => 'datetime',
            'analyzed_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('status', ConversationStatus::Active);
    }

    #[Scope]
    protected function closed(Builder $query): Builder
    {
        return $query->where('status', ConversationStatus::Closed);
    }

    /**
     * Threads that have been silent since the given cutoff.
     */
    #[Scope]
    protected function idleSince(Builder $query, Carbon $cutoff): Builder
    {
        return $query->where('last_message_at', '<=', $cutoff);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /**
     * Start the idle clock without disturbing an already running one, so
     * repeated "still quiet" heartbeats do not keep pushing the deadline out.
     */
    public function beginIdlePeriod(): void
    {
        if ($this->idle_since !== null) {
            return;
        }

        $this->forceFill(['idle_since' => now()])->save();
    }

    /**
     * Note that the student is talking again, so the idle sweep leaves this
     * thread alone and a fresh report is not generated for the same moment.
     */
    public function recordActivity(): void
    {
        $this->forceFill([
            'last_message_at' => now(),
            'idle_since' => null,
            'status' => ConversationStatus::Active,
            'closed_at' => null,
            'trigger' => null,
        ])->save();
    }

    public function close(string $trigger): void
    {
        $this->forceFill([
            'status' => ConversationStatus::Closed,
            'trigger' => $trigger,
            'closed_at' => now(),
        ])->save();
    }

    /**
     * Store a message and keep the denormalised counters and clocks in step.
     */
    public function appendMessage(Message $message): Message
    {
        $message->conversation()->associate($this);

        return DB::transaction(function () use ($message): Message {
            $message->save();

            $this->forceFill([
                'last_message_at' => now(),
                'idle_since' => null,
                'status' => ConversationStatus::Active,
                'closed_at' => null,
                'trigger' => null,
                'message_count' => $this->messages()->count(),
            ])->save();

            return $message;
        });
    }

    /**
     * Build a title from the opening line of the thread.
     */
    public static function titleFrom(string $firstMessage): string
    {
        return Str::limit($firstMessage, 60);
    }
}
