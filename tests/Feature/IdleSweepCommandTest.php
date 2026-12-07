<?php

namespace Tests\Feature;

use App\Jobs\AnalyzeConversation;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The scheduled sweep is the server-side safety net.
 *
 * The browser reports a chat when it closes and when its own idle timer fires,
 * but a student can close a laptop, lose signal, or walk away from an open tab.
 * This sweep catches every conversation that has gone quiet regardless.
 */
class IdleSweepCommandTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_reports_a_chat_that_has_gone_quiet(): void
    {
        Queue::fake();

        $student = User::factory()->students()->create();
        $conversation = Conversation::factory()->forUser($student)->idleFor(5)->create();

        $this->artisan('chats:analyze-idle')
            ->expectsOutputToContain('1 quiet conversation')
            ->assertSuccessful();

        Queue::assertPushed(
            AnalyzeConversation::class,
            fn (AnalyzeConversation $job): bool => $job->conversation->is($conversation),
        );

        $conversation->refresh();

        $this->assertNotNull($conversation->closed_at);
        $this->assertSame(Conversation::TRIGGER_SCHEDULED, $conversation->trigger);
    }

    #[Test]
    public function it_leaves_a_recent_chat_alone(): void
    {
        Queue::fake();

        $conversation = Conversation::factory()->create([
            'last_message_at' => now()->subSeconds(20),
        ]);

        $this->artisan('chats:analyze-idle')
            ->expectsOutputToContain('No conversations have gone quiet')
            ->assertSuccessful();

        Queue::assertNothingPushed();
        $this->assertNull($conversation->refresh()->closed_at);
    }

    #[Test]
    public function it_leaves_an_already_reported_chat_alone(): void
    {
        Queue::fake();

        $conversation = Conversation::factory()->idleFor(10)->analysed()->create();

        $this->artisan('chats:analyze-idle')->assertSuccessful();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function an_empty_chat_is_not_reported(): void
    {
        Queue::fake();

        // A thread the student opened and abandoned has nothing to analyse, and
        // reporting it would put empty entries in a teacher's inbox.
        $conversation = Conversation::factory()->create([
            'last_message_at' => null,
            'idle_since' => null,
        ]);

        $this->artisan('chats:analyze-idle')
            ->expectsOutputToContain('No conversations have gone quiet')
            ->assertSuccessful();

        Queue::assertNothingPushed();
    }

    #[Test]
    public function the_idle_timeout_comes_from_configuration(): void
    {
        Queue::fake();

        config()->set('centimiter.chat.idle_timeout_minutes', 10);

        // Quiet for five minutes, which is fine on a ten minute timeout.
        Conversation::factory()->create(['last_message_at' => now()->subMinutes(5)]);

        // Quiet for fifteen, which is not.
        Conversation::factory()->create(['last_message_at' => now()->subMinutes(15)]);

        $this->artisan('chats:analyze-idle')
            ->expectsOutputToContain('older than 10 minute')
            ->assertSuccessful();

        $this->assertCount(1, Queue::pushedJobs()[AnalyzeConversation::class] ?? []);
    }

    #[Test]
    public function the_sweep_is_bounded_per_run(): void
    {
        Queue::fake();

        Conversation::factory()->count(5)->create([
            'last_message_at' => now()->subMinutes(30),
        ]);

        $this->artisan('chats:analyze-idle', ['--limit' => 2])
            ->expectsOutputToContain('2 quiet conversation')
            ->assertSuccessful();

        // A long backlog is worked through over several minutes rather than
        // dispatching an unbounded batch.
        $this->assertCount(2, Queue::pushedJobs()[AnalyzeConversation::class] ?? []);
    }

    #[Test]
    public function the_sweep_is_scheduled_every_minute(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains($event->command ?? '', 'chats:analyze-idle'));

        $this->assertCount(1, $events, 'The sweep must be scheduled exactly once.');
        $this->assertSame('* * * * *', $events->first()->expression);
    }

    #[Test]
    public function the_sweep_cannot_run_twice_at_once(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains($event->command ?? '', 'chats:analyze-idle'));

        // Without this, two scheduler ticks a minute apart would both dispatch
        // an analysis for the same conversation.
        $this->assertTrue($event->withoutOverlapping, 'The sweep must use withoutOverlapping.');
    }
}
