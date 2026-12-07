<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\EndConversationRequest;
use App\Http\Requests\Chat\SendMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Chat\ChatAgent;
use App\Services\Chat\ConversationIdleMonitor;
use App\Services\Chat\VoiceTurn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    public function __construct(private readonly ConversationIdleMonitor $monitor) {}

    /**
     * Add a turn to a thread, spoken or typed.
     */
    public function store(
        SendMessageRequest $request,
        Conversation $conversation,
        ChatAgent $agent,
    ): JsonResponse {
        $voice = $request->isVoiceTurn()
            ? new VoiceTurn(
                transcript: $request->messageContent(),
                confidence: $request->filled('voice_confidence')
                    ? (float) $request->input('voice_confidence')
                    : null,
                locale: $request->string('voice_locale')->toString() ?: null,
                features: $request->voiceFeatures(),
            )
            : null;

        $turn = $agent->replyTo($conversation, $request->messageContent(), $voice);

        if ($voice !== null && $request->hasFile('voice_audio')) {
            $this->storeVoiceAudio($request, $conversation, $turn->studentMessage);
        }

        // The first message names the thread, so a student's list of chats is
        // readable without opening each one. `message_count` is 2 by this point
        // because the student's message and the reply have both been stored.
        if ($conversation->title === Conversation::DEFAULT_TITLE && $conversation->messages()->count() === 2) {
            $conversation->forceFill([
                'title' => Conversation::titleFrom($turn->studentMessage->content),
            ])->save();
        }

        return response()->json([
            'student_message' => $this->payload($turn->studentMessage),
            'assistant_message' => $this->payload($turn->assistantMessage),
            'emotion' => [
                'value' => $turn->signal->emotion->value,
                'label' => $turn->signal->emotion->label(),
                'emoji' => $turn->signal->emotion->emoji(),
            ],
            'risk_score' => $turn->signal->riskScore,
            'needs_crisis_support' => $turn->signal->needsCrisisSupport,
            'degraded' => $turn->usedFallback,
            'idle_timeout_seconds' => $this->monitor->idleTimeoutMinutes() * 60,
        ]);
    }

    /**
     * End a chat, analyse it and email the report.
     *
     * Reached by the End chat button and by the browser's idle timer while the
     * student is still on the page, so the work is done now and the result is
     * returned for the page to show live. The unload beacon below cannot wait
     * for a reply, so it stays queued.
     *
     * Only staff see their own report on screen. A student is never shown the
     * analysis of their chat — it goes privately to their parent or school
     * contact — so their response carries reassurance only.
     */
    public function end(
        EndConversationRequest $request,
        Conversation $conversation,
    ): JsonResponse {
        $analysis = $this->monitor->reportNow($conversation, $request->conversationTrigger());
        $conversation->refresh();
        $isStaff = $request->user()->canReviewChats();

        return response()->json([
            'status' => 'reported',
            'conversation_id' => $conversation->getKey(),
            'trigger' => $conversation->trigger,
            'audience' => $isStaff ? 'staff' : 'student',
            'analysis' => ($analysis === null || ! $isStaff) ? null : [
                'emotion' => [
                    'value' => $analysis->dominant_emotion->value,
                    'label' => $analysis->dominant_emotion->label(),
                    'emoji' => $analysis->dominant_emotion->emoji(),
                ],
                'summary' => $analysis->summary,
                'emailed' => $analysis->wasReported(),
                'emailed_to' => $analysis->report_recipients ?? [],
            ],
        ]);
    }

    /**
     * The browser's unload beacon cannot send a CSRF token with a `POST`, so it
     * authenticates with the session cookie alone and is protected by a signed
     * URL instead. `navigator.sendBeacon` posts a `text/plain` body, which
     * Laravel does not parse, so the trigger travels as a query parameter.
     */
    public function endOnUnload(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'This link has expired.');

        $trigger = $request->query('trigger') === Conversation::TRIGGER_BROWSER_CLOSED
            ? Conversation::TRIGGER_BROWSER_CLOSED
            : Conversation::TRIGGER_MANUAL;

        $this->monitor->report($conversation, $trigger);

        return response()->json(['status' => 'reported']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Message $message): array
    {
        return [
            'id' => $message->getKey(),
            'role' => $message->role->value,
            'content' => $message->content,
            'is_voice' => $message->is_voice,
            'voice_confidence' => $message->voice_confidence,
            'has_voice_audio' => $message->hasVoiceAudio(),
            'voice_audio_url' => $message->hasVoiceAudio()
                ? route('messages.audio', $message)
                : null,
            'emotion' => $message->emotion?->label(),
            'voice_tone' => $message->hasVoiceTone() ? [
                'value' => $message->voice_emotion->value,
                'label' => $message->voice_emotion->label(),
                'emoji' => $message->voice_emotion->emoji(),
                'score' => $message->voice_emotion_score,
                'cues' => $message->voice_cues ?? [],
            ] : null,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * Persist the raw microphone recording for teacher/admin review.
     */
    private function storeVoiceAudio(SendMessageRequest $request, Conversation $conversation, Message $message): void
    {
        $file = $request->file('voice_audio');

        if ($file === null || ! $file->isValid()) {
            return;
        }

        $disk = (string) config('centimiter.student_voice.disk', 'local');
        $directory = trim((string) config('centimiter.student_voice.directory', 'voice-messages'), '/');

        $path = $file->store("{$directory}/{$conversation->getKey()}", $disk);

        if ($path === false) {
            return;
        }

        $message->forceFill([
            'voice_audio_path' => $path,
            'voice_audio_mime' => $file->getMimeType(),
            'voice_audio_size' => $file->getSize(),
        ])->save();
    }
}
