<?php

namespace App\Http\Controllers\Teacher;

use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\AcknowledgeAnalysisRequest;
use App\Models\ChatAnalysis;
use App\Models\Message;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AnalysisController extends Controller
{
    /**
     * The full picture for one analysis: the report, and the transcript it was
     * based on so a teacher can check the finding against the actual words.
     */
    public function show(ChatAnalysis $analysis): View
    {
        Gate::authorize('view', $analysis);

        $analysis->load(['user', 'conversation']);

        $messages = $analysis->conversation
            ->messages()
            ->whereIn('role', [MessageRole::Student, MessageRole::Assistant])
            ->oldest('id')
            ->get();

        return view('teacher.analysis', [
            'analysis' => $analysis,
            'messages' => $messages,
            'voiceTones' => $messages->filter(fn (Message $message): bool => $message->hasVoiceTone())->values(),
            'emotions' => $analysis->rankedEmotions()->filter(fn (array $entry): bool => $entry['score'] > 0)->values(),
            'timeline' => $this->timeline($analysis),
            'categories' => $analysis->bullyCategoryList(),
            'quotes' => collect($analysis->key_quotes ?? [])->filter(),
            'recommendations' => $analysis->recommendationList(),
        ]);
    }

    /**
     * Record that a human has seen this, optionally with a note.
     */
    public function update(AcknowledgeAnalysisRequest $request, ChatAnalysis $analysis): RedirectResponse
    {
        // Reopening has to clear the acknowledgement columns rather than merely
        // omit them, otherwise a re-opened report would stay out of the
        // "not yet reviewed" filter for ever.
        if (! $request->boolean('acknowledged', true)) {
            $analysis->forceFill([
                'acknowledged_by' => null,
                'acknowledged_at' => null,
            ])->save();

            return back()->with('status', 'Reopened.');
        }

        $analysis->fill(array_filter([
            'teacher_note' => $request->string('teacher_note')->toString() ?: null,
        ], static fn (mixed $value): bool => $value !== null))->save();

        $analysis->forceFill([
            'acknowledged_by' => $request->user()->getKey(),
            'acknowledged_at' => now(),
        ])->save();

        return back()->with('status', 'Saved.');
    }

    /**
     * Join each timeline entry back to the message it describes, so the report
     * can point at the exact turn.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function timeline(ChatAnalysis $analysis): Collection
    {
        $entries = collect($analysis->emotion_timeline ?? [])
            ->filter(fn (mixed $entry): bool => is_array($entry) && isset($entry['message_id']));

        if ($entries->isEmpty()) {
            return collect();
        }

        $messages = $analysis->conversation
            ->messages()
            ->whereIn('id', $entries->pluck('message_id')->all())
            ->get()
            ->keyBy('id');

        return $entries
            ->map(fn (array $entry): ?array => isset($messages[$entry['message_id']])
                ? [
                    'message' => $messages[$entry['message_id']],
                    'emotion' => Emotion::tryFrom((string) $entry['emotion']) ?? Emotion::Neutral,
                    'score' => (int) ($entry['score'] ?? 0),
                ]
                : null)
            ->filter()
            ->values();
    }
}
