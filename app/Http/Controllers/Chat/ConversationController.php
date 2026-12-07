<?php

namespace App\Http\Controllers\Chat;

use App\Enums\ConversationStatus;
use App\Enums\MessageRole;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\Chat\ConversationIdleMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

class ConversationController extends Controller
{
    public function index(Request $request, ConversationIdleMonitor $monitor): View
    {
        $conversations = Conversation::query()
            ->whereBelongsTo($request->user())
            ->with(['latestAnalysis', 'review'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(12);

        return view('chat.index', [
            'conversations' => $conversations,
            'idleTimeoutMinutes' => $monitor->idleTimeoutMinutes(),
        ]);
    }

    /**
     * Open a blank thread so the interface has something to attach the
     * opening message to.
     */
    public function store(Request $request): RedirectResponse
    {
        $conversation = Conversation::create([
            'user_id' => $request->user()->getKey(),
            'title' => Conversation::DEFAULT_TITLE,
            'status' => ConversationStatus::Active,
        ]);

        return redirect()->route('chat.show', $conversation);
    }

    public function show(Request $request, Conversation $conversation, ConversationIdleMonitor $monitor): View
    {
        Gate::authorize('view', $conversation);

        $conversation->load(['messages' => fn ($query) => $query->oldest('id'), 'latestAnalysis', 'review']);

        // A thread that has already been closed and reported is read-only, so a
        // student cannot keep talking on a chat a teacher has been alerted about.
        $isFinished = $conversation->status === ConversationStatus::Closed
            && $conversation->analyzed_at !== null;

        return view('chat.show', [
            'conversation' => $conversation,
            'isFinished' => $isFinished,
            'idleTimeoutMinutes' => $monitor->idleTimeoutMinutes(),
            'idleTimeoutSeconds' => $monitor->idleTimeoutMinutes() * 60,
            'studentMessageCount' => $conversation->messages
                ->where('role', MessageRole::Student)
                ->count(),
            'closeBeaconUrl' => $this->closeBeaconUrl($conversation),
        ]);
    }

    /**
     * The URL the browser beacons to when the tab goes away.
     *
     * `navigator.sendBeacon` cannot attach a CSRF token, so this endpoint is
     * protected by a signature instead. The link is built here rather than in
     * the view so the expiry and the trigger stay in one place, and it is only
     * generated for a chat that could still be reported.
     */
    private function closeBeaconUrl(Conversation $conversation): string
    {
        if ($conversation->analyzed_at !== null) {
            return '';
        }

        return URL::temporarySignedRoute(
            'chat.close',
            now()->addMinutes(15),
            [
                'conversation' => $conversation->getKey(),
                'trigger' => Conversation::TRIGGER_BROWSER_CLOSED,
            ],
        );
    }
}
