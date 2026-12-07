<?php

namespace App\Services\Chat;

use App\Enums\AnalysisStatus;
use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Enums\RiskLevel;
use App\Models\ChatAnalysis;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiGatewayException;
use App\Services\Ai\SchemaReader;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Turns a finished conversation into the emotion and bullying report that is
 * stored, shown to teachers, and emailed.
 *
 * The model supplies the judgement; this class is responsible for making that
 * judgement safe to act on. It clamps every score, fills in the whole emotion
 * vocabulary so the dashboard can always draw a complete picture, verifies that
 * every quote really appears in the transcript, reconciles the model with the
 * per-message lexicon flags, and falls back to a purely local assessment when the
 * gateway is unavailable. A report is always produced, because an alert a
 * teacher can triage is far better than silence.
 */
class ConversationAnalyzer
{
    /**
     * Floor score attributed to an emotion the lexicon clearly saw but the model
     * did not mention, so a strong keyword signal is never discarded.
     */
    private const LEXICON_EMOTION_FLOOR = 55;

    /**
     * A voice tone at or above this score is counted in the emotion breakdown.
     * It is capped at {@see VOICE_EMOTION_FLOOR} because tone is an estimate:
     * it can surface a feeling the words hid, but never dominate on its own.
     */
    private const VOICE_EMOTION_MIN_SCORE = 60;

    private const VOICE_EMOTION_FLOOR = 45;

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly SchemaReader $schemaReader,
        private readonly LexiconScanner $scanner,
        private readonly PromptFactory $prompts,
    ) {}

    /**
     * Analyse a conversation and persist the result.
     */
    public function analyze(Conversation $conversation): ChatAnalysis
    {
        // A complete placeholder row is written up front, so the record is valid on its
        // own and a crash part-way through leaves a readable "analysing" entry
        // for a teacher rather than a half-written one.
        $analysis = $conversation->analyses()->firstOrNew([
            'conversation_id' => $conversation->id,
        ]);

        $analysis->fill([
            'user_id' => $conversation->user_id,
            'status' => AnalysisStatus::Analyzing,
            'emotions' => array_fill_keys(Emotion::values(), 0),
            'dominant_emotion' => Emotion::Neutral,
            'dominant_emotion_score' => 0,
            'emotion_timeline' => [],
            'bully_detected' => false,
            'bully_score' => 0,
            'risk_level' => RiskLevel::Low,
            'bully_categories' => [],
            'key_quotes' => [],
            'summary' => 'Analysis in progress.',
            'recommendations' => [],
        ])->save();

        $studentMessages = $this->studentMessages($conversation);
        $report = $this->buildReport($conversation, $studentMessages);

        $analysis->fill([
            'status' => AnalysisStatus::Completed,
            'summary' => $report->summary,
            'emotions' => $report->emotions,
            'dominant_emotion' => $report->dominantEmotion,
            'dominant_emotion_score' => $report->dominantEmotionScore,
            'emotion_timeline' => $report->emotionTimeline,
            'bully_detected' => $report->bullyDetected,
            'bully_score' => $report->bullyScore,
            'risk_level' => $report->riskLevel(),
            'bully_categories' => array_map(
                static fn (BullyCategory $category): string => $category->value,
                $report->bullyCategories,
            ),
            'key_quotes' => array_map(fn (array $quote): array => [
                'quote' => $quote['quote'],
                'category' => $quote['category']?->value,
                'why' => $quote['why'],
            ], $report->keyQuotes),
            'recommendations' => $report->recommendations,
            'model_used' => $report->model,
            'analyzed_at' => now(),
        ])->save();

        $conversation->forceFill(['analyzed_at' => now()])->save();

        return $analysis->refresh();
    }

    /**
     * @param  Collection<int, Message>  $studentMessages
     */
    private function buildReport(Conversation $conversation, Collection $studentMessages): ConversationReport
    {
        if ($studentMessages->isEmpty()) {
            return $this->emptyReport();
        }

        try {
            return $this->modelReport($conversation, $studentMessages);
        } catch (AiGatewayException $exception) {
            Log::warning('Centimiter analysis fell back to local scoring.', [
                'conversation_id' => $conversation->id,
                'reason' => $exception->getMessage(),
            ]);

            return $this->localReport($studentMessages);
        }
    }

    /**
     * @param  Collection<int, Message>  $studentMessages
     */
    private function modelReport(Conversation $conversation, Collection $studentMessages): ConversationReport
    {
        $decoded = $this->schemaReader->read($this->gateway, [[
            'role' => 'user',
            'content' => $this->prompts->conversationAnalysis(
                $conversation->user,
                $studentMessages->count(),
                $this->reportTranscript($conversation),
            ),
        ]]);

        $emotions = $this->normaliseEmotions($decoded->array('emotions'), $studentMessages);
        $categories = $this->normaliseCategories($decoded->array('bully_categories'), $studentMessages);

        // The lexicon is an independent safety signal, so its worst reading is a
        // floor on the score. A model that reports "everything is fine" cannot
        // talk the report down when the student's own words contain a clear
        // threat or a self-harm statement.
        $bullyScore = max(
            $this->normaliseScore($decoded->get('bully_score')),
            $this->worstLexiconRisk($studentMessages),
        );

        return new ConversationReport(
            summary: $this->normaliseSummary($decoded->get('summary'), $bullyScore),
            emotions: $emotions,
            dominantEmotion: $this->dominantEmotion($decoded->get('dominant_emotion'), $emotions),
            dominantEmotionScore: max(array_values($emotions) ?: [0]),
            emotionTimeline: $this->normaliseTimeline($decoded->array('emotion_timeline'), $studentMessages),
            bullyDetected: (bool) $decoded->get('bully_detected') || $this->exceedsFlagThreshold($bullyScore),
            bullyScore: $bullyScore,
            bullyCategories: $categories,
            keyQuotes: $this->normaliseQuotes($decoded->array('key_quotes'), $studentMessages),
            recommendations: $this->normaliseRecommendations($decoded->array('recommendations')),
            model: $decoded->model,
        );
    }

    /**
     * Only student messages, oldest first, for analysis and reporting.
     *
     * @return Collection<int, Message>
     */
    private function studentMessages(Conversation $conversation): Collection
    {
        return $conversation->messages()
            ->where('role', MessageRole::Student)
            ->oldest('id')
            ->get();
    }

    /**
     * The full transcript sent with the analysis prompt and the report email.
     * Every student + assistant message, oldest first — no truncation, so a
     * 1-2 minute idle silence still reports the whole chat, not a window.
     */
    private function reportTranscript(Conversation $conversation): array
    {
        return $conversation->messages()
            ->whereIn('role', [MessageRole::Student, MessageRole::Assistant])
            ->oldest('id')
            ->get()
            ->values()
            ->map(fn (Message $message): string => $this->transcriptLine($message))
            ->all();
    }

    private function transcriptLine(Message $message): string
    {
        $speaker = $message->role === MessageRole::Student ? 'STUDENT' : 'AI COMPANION';

        if ($message->is_voice) {
            $confidence = $message->voice_confidence === null
                ? 'unknown'
                : number_format($message->voice_confidence, 2);

            $speaker .= " (spoken, recognition confidence {$confidence}";

            if ($message->hasVoiceTone()) {
                $speaker .= '; voice tone: '.$message->voiceToneSummary();
            }

            $speaker .= ')';
        }

        return "{$speaker}: {$message->content}";
    }

    /**
     * Fill in the whole emotion vocabulary so the dashboard can always render a
     * complete spectrum, then raise anything the lexicon saw that the model missed.
     *
     * @param  array<mixed>  $reported
     * @param  Collection<int, Message>  $studentMessages
     * @return array<string, int>
     */
    /**
     * The highest risk score the lexicon gives any single student message.
     *
     * @param  Collection<int, Message>  $studentMessages
     */
    private function worstLexiconRisk(Collection $studentMessages): int
    {
        return $studentMessages
            ->map(fn (Message $message): int => $this->scanner->scan($message->content)->riskScore)
            ->max() ?? 0;
    }

    private function normaliseEmotions(array $reported, Collection $studentMessages): array
    {
        $emotions = [];

        foreach (Emotion::cases() as $emotion) {
            $emotions[$emotion->value] = $this->normaliseScore($reported[$emotion->value] ?? 0);
        }

        // The lexicon is an independent signal. Where it saw a feeling clearly
        // and the model reported nothing, the floor wins. The scanner is asked
        // directly rather than trusting a value stored on the message, so a
        // lexicon change takes effect immediately instead of leaving stale
        // readings in the database.
        foreach ($studentMessages as $message) {
            $emotion = $this->scanner->scan($message->content)->emotion;

            if ($emotion === Emotion::Neutral) {
                continue;
            }

            $emotions[$emotion->value] = max(
                $emotions[$emotion->value],
                self::LEXICON_EMOTION_FLOOR,
            );
        }

        foreach ($studentMessages as $message) {
            if (! $this->hasStrongVoiceTone($message)) {
                continue;
            }

            $emotions[$message->voice_emotion->value] = max(
                $emotions[$message->voice_emotion->value],
                self::VOICE_EMOTION_FLOOR,
            );
        }

        return $emotions;
    }

    /**
     * @param  array<mixed>  $reported
     * @param  Collection<int, Message>  $studentMessages
     * @return list<BullyCategory>
     */
    private function normaliseCategories(array $reported, Collection $studentMessages): array
    {
        $categories = collect($reported)
            ->map(fn (mixed $category): ?BullyCategory => BullyCategory::tryFrom((string) $category))
            ->filter();

        // Self-harm flags from the lexicon are unioned in rather than trusting
        // the model, and it is the finding a school most needs to see.
        foreach ($studentMessages as $message) {
            foreach ($this->scanner->scan($message->content)->flags as $flag) {
                $categories->push($flag);
            }
        }

        return $categories
            ->unique(fn (BullyCategory $category): string => $category->value)
            ->sortByDesc(fn (BullyCategory $category): int => $category->isImmediateDanger() ? 1 : 0)
            ->values()
            ->all();
    }

    /**
     * @param  array<mixed>  $reported
     * @param  Collection<int, Message>  $studentMessages
     * @return list<array{message_id: int, emotion: string, score: int}>
     */
    private function normaliseTimeline(array $reported, Collection $studentMessages): array
    {
        $messagesById = $studentMessages->keyBy('id');

        return collect($reported)
            ->map(function (mixed $entry) use ($messagesById): ?array {
                if (! is_array($entry)) {
                    return null;
                }

                $message = $messagesById->get((int) ($entry['message_id'] ?? 0));

                if (! $message instanceof Message) {
                    return null;
                }

                $emotion = Emotion::tryFrom((string) ($entry['emotion'] ?? ''))
                    ?? $this->scanner->scan($message->content)->emotion;

                return [
                    'message_id' => $message->id,
                    'emotion' => $emotion->value,
                    'score' => $this->normaliseScore($entry['score'] ?? 0),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Quotes are verified against the transcript, because a paraphrased or
     * invented quote in a safeguarding report is worse than no quote at all.
     *
     * @param  array<mixed>  $reported
     * @param  Collection<int, Message>  $studentMessages
     * @return list<array{quote: string, category: BullyCategory|null, why: string|null}>
     */
    private function normaliseQuotes(array $reported, Collection $studentMessages): array
    {
        $maxLength = (int) config('centimiter.report.max_excerpt_length');
        $haystacks = $studentMessages->map(fn (Message $message): string => mb_strtolower($message->content));

        return collect($reported)
            ->map(function (mixed $entry) use ($haystacks, $maxLength): ?array {
                if (! is_array($entry)) {
                    return null;
                }

                $quote = trim((string) ($entry['quote'] ?? ''));

                if ($quote === '') {
                    return null;
                }

                $needle = mb_strtolower(Str::limit($quote, $maxLength, ''));

                if (! $haystacks->contains(fn (string $text): bool => str_contains($text, $needle))) {
                    return null;
                }

                return [
                    'quote' => Str::limit($quote, $maxLength, '…'),
                    'category' => BullyCategory::tryFrom((string) ($entry['category'] ?? '')),
                    'why' => isset($entry['why'])
                        ? Str::limit(trim((string) $entry['why']), 160, '…')
                        : null,
                ];
            })
            ->filter()
            ->take(5)
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    private function normaliseRecommendations(array $reported): array
    {
        return collect($reported)
            ->map(static fn (mixed $recommendation): string => Str::limit(trim((string) $recommendation), 200, '…'))
            ->filter()
            ->unique()
            ->take(4)
            ->values()
            ->all();
    }

    private function normaliseSummary(mixed $summary, int $bullyScore): string
    {
        $text = trim((string) $summary);

        if ($text !== '') {
            return Str::limit($text, 900, '…');
        }

        // The model returned nothing usable; say so rather than emailing a blank
        // report into a safeguarding inbox.
        return 'Automated analysis could not summarise this conversation. '
            ."The recorded safety score was {$bullyScore} out of 100 and should be reviewed manually.";
    }

    /**
     * @param  array<string, int>  $emotions
     */
    private function dominantEmotion(mixed $reported, array $emotions): Emotion
    {
        $declared = Emotion::tryFrom((string) $reported);

        if ($declared instanceof Emotion && ($emotions[$declared->value] ?? 0) > 0) {
            return $declared;
        }

        arsort($emotions);

        return Emotion::tryFrom((string) array_key_first($emotions)) ?? Emotion::Neutral;
    }

    private function hasStrongVoiceTone(Message $message): bool
    {
        return $message->hasVoiceTone()
            && $message->voice_emotion !== Emotion::Neutral
            && (int) $message->voice_emotion_score >= self::VOICE_EMOTION_MIN_SCORE;
    }

    private function exceedsFlagThreshold(int $bullyScore): bool
    {
        return $bullyScore >= (int) config('centimiter.risk.flag_score');
    }

    private function normaliseScore(mixed $value): int
    {
        return max(0, min(100, (int) round((float) $value)));
    }

    /**
     * A chat the gateway could not read at all, scored from the lexicon alone.
     *
     * @param  Collection<int, Message>  $studentMessages
     */
    private function localReport(Collection $studentMessages): ConversationReport
    {
        $emotions = array_fill_keys(Emotion::values(), 0);
        $categories = [];
        $quotes = [];
        $worstScore = 0;

        foreach ($studentMessages as $message) {
            $signal = $this->scanner->scan($message->content);

            $emotions[$signal->emotion->value] = min(100, $emotions[$signal->emotion->value] + 25);

            if ($this->hasStrongVoiceTone($message)) {
                $emotions[$message->voice_emotion->value] = min(100, $emotions[$message->voice_emotion->value] + 15);
            }

            $worstScore = max($worstScore, $signal->riskScore);

            foreach ($signal->flags as $flag) {
                $categories[$flag->value] ??= $flag;

                $quotes[] = [
                    'quote' => Str::limit($message->content, (int) config('centimiter.report.max_excerpt_length'), '…'),
                    'category' => $flag,
                    'why' => 'Matched an automatic keyword check for '.mb_strtolower($flag->label()).'.',
                ];
            }
        }

        arsort($emotions);
        $dominant = Emotion::tryFrom((string) array_key_first($emotions)) ?? Emotion::Neutral;

        return new ConversationReport(
            summary: 'Automated analysis was unavailable for this chat, so it has been scored from '
                ."keyword checks alone. The highest safety score was {$worstScore} out of 100. "
                .'A teacher should read the transcript directly.',
            emotions: array_replace(array_fill_keys(Emotion::values(), 0), $emotions),
            dominantEmotion: $dominant,
            dominantEmotionScore: $emotions[$dominant->value],
            emotionTimeline: $studentMessages->map(fn (Message $message): array => [
                'message_id' => $message->id,
                'emotion' => $this->scanner->scan($message->content)->emotion->value,
                'score' => $message->risk_score ?? 0,
            ])->values()->all(),
            bullyDetected: $categories !== [],
            bullyScore: $worstScore,
            bullyCategories: array_values($categories),
            keyQuotes: array_slice($quotes, 0, 5),
            recommendations: [
                'The AI assistant was unavailable for this chat, so this report uses keyword checks only. '
                .'A teacher should read the transcript directly.',
            ],
            model: 'local-lexicon',
        );
    }

    private function emptyReport(): ConversationReport
    {
        return new ConversationReport(
            summary: 'This conversation contained no messages from the student.',
            emotions: array_fill_keys(Emotion::values(), 0),
            dominantEmotion: Emotion::Neutral,
            dominantEmotionScore: 0,
            emotionTimeline: [],
            bullyDetected: false,
            bullyScore: 0,
            bullyCategories: [],
            keyQuotes: [],
            recommendations: [],
            model: 'no-content',
        );
    }
}
