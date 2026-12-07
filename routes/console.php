<?php

use App\Console\Commands\AnalyzeIdleConversations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled reporting
|--------------------------------------------------------------------------
|
| The browser reports a chat when it closes and when its own idle timer fires,
| but a student can close a laptop, lose signal, or walk away from an open tab.
| This sweep catches every conversation that has gone quiet for longer than
| `centimiter.chat.idle_timeout_minutes` and reports it, so no chat is silently
| lost. Without `onOneServer()` every scheduler node would report the same
| thread; `withoutOverlapping()` stops a slow run from racing the next tick.
|
*/

Schedule::command(AnalyzeIdleConversations::class)
    ->everyMinute()
    ->onOneServer()
    ->withoutOverlapping(5);
