<?php

namespace App\Services\Chat;

use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Enums\MessageRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiGatewayException;
use App\Services\Ai\SchemaReader;
use Illuminate\Support\Facades\Log;

/**
 * Drives a single exchange between a student and Sentimeter.ai.
 *
 * Each turn does three things, in this order:
 *
 *  1. The lexicon scanner reads the message. This always succeeds and is what
 *     the student sees in the UI as the live emotion label.
 *  2. The model is asked for the reply and, in the same pass, a structured
 *     emotion read. Both come from one round trip.
 *  3. A safeguarding reply is prepended when the message needs it, so crisis
 *     language always reaches the student even if the model's tone drifts.
 *
 * If the gateway is unavailable the student still gets a useful, safe reply from
 * {@see fallbackReply()}; the turn is flagged so the interface can be honest
 * about it rather than pretending the AI replied.
 */
class ChatAgent
{
    public function __construct(
        private readonly AiGateway $gateway,
        private readonly SchemaReader $schemaReader,
        private readonly LexiconScanner $scanner,
        private readonly PromptFactory $prompts,
        private readonly VoiceToneAnalyzer $voiceTone,
    ) {}

    public function replyTo(Conversation $conversation, string $content, ?VoiceTurn $voice = null): AgentTurn
    {
        $student = $conversation->user;
        $lexicon = $this->scanner->scan($content);
        $usedFallback = false;

        // Stored first so the message is never lost, then refined below once the
        // model has had a look. The lexicon values are the floor, not the answer:
        // they catch what a keyword list can see, and the model catches context.
        $studentMessage = $conversation->appendMessage(new Message([
            'role' => MessageRole::Student,
            'content' => $content,
            'is_voice' => $voice !== null,
            'voice_confidence' => $voice?->confidence,
            'voice_locale' => $voice?->locale,
            'emotion' => $lexicon->emotion,
            'risk_score' => $lexicon->riskScore,
            'risk_flags' => $lexicon->toArray()['risk_flags'],
        ]));

        try {
            [$reply, $signal] = $this->modelTurn($conversation, $student, $content, $lexicon);
        } catch (AiGatewayException $exception) {
            Log::warning('Sentimeter chat fell back to a scripted reply.', [
                'conversation_id' => $conversation->id,
                'reason' => $exception->getMessage(),
            ]);

            $reply = $this->fallbackReply($lexicon);
            $signal = $lexicon;
            $usedFallback = true;
        }

        $tone = $voice !== null
            ? $this->voiceTone->analyze($voice->features, $content, $signal->emotion)
            : null;

        $studentMessage->forceFill([
            'emotion' => $signal->emotion,
            'risk_score' => $signal->riskScore,
            'risk_flags' => $signal->toArray()['risk_flags'],
            'voice_features' => $tone?->features,
            'voice_emotion' => $tone?->emotion,
            'voice_emotion_score' => $tone?->score,
            'voice_cues' => $tone?->cues,
        ])->save();

        $assistantMessage = $conversation->appendMessage(new Message([
            'role' => MessageRole::Assistant,
            'content' => $reply,
        ]));

        return new AgentTurn(
            studentMessage: $studentMessage,
            assistantMessage: $assistantMessage,
            signal: $signal,
            usedFallback: $usedFallback,
        );
    }

    /**
     * One model call for the reply plus the structured emotion read.
     *
     * The reply is requested first because it is what the student is waiting on;
     * the emotion read is asked for afterwards and degrades to the lexicon result
     * on its own if it fails.
     *
     * @return array{0: string, 1: EmotionSignal}
     */
    private function modelTurn(
        Conversation $conversation,
        User $student,
        string $content,
        EmotionSignal $lexicon,
    ): array {
        $system = $this->prompts->system($student, $lexicon);
        $transcript = $this->prompts->transcript($conversation);

        // The just-saved student message is already the last transcript entry.
        array_pop($transcript);

        $reply = $this->gateway->complete([
            ['role' => 'system', 'content' => $system],
            ...$transcript,
            ['role' => 'user', 'content' => $content],
        ], [
            'temperature' => 0.7,
            'max_tokens' => 350,
        ])->content;

        return [
            $this->withSafeguarding($reply, $lexicon),
            $this->structuredSignal($content, $lexicon),
        ];
    }

    /**
     * Ask the model to classify the message, falling back to the lexicon.
     */
    private function structuredSignal(string $content, EmotionSignal $lexicon): EmotionSignal
    {
        try {
            $decoded = $this->schemaReader->read($this->gateway, [[
                'role' => 'user',
                'content' => $this->prompts->emotionRead(
                    $content,
                    Emotion::values(),
                    BullyCategory::values(),
                ),
            ]]);
        } catch (AiGatewayException) {
            return $lexicon;
        }

        $emotion = Emotion::tryFrom((string) ($decoded->get('emotion') ?? '')) ?? $lexicon->emotion;

        $flags = collect($decoded->array('bully_categories'))
            ->map(fn (mixed $category): ?BullyCategory => BullyCategory::tryFrom((string) $category))
            ->filter()
            ->unique(fn (BullyCategory $category): string => $category->value)
            ->values()
            ->all();

        // The lexicon flags self-harm phrases directly, so they are unioned in
        // rather than trusting the model to catch them.
        if ($lexicon->hasFlag(BullyCategory::SelfHarmIdeation)) {
            $flags = [...$flags, BullyCategory::SelfHarmIdeation];
        }

        return new EmotionSignal(
            emotion: $emotion,
            riskScore: min(100, max((int) $decoded->get('bully_score', 0), $lexicon->riskScore)),
            flags: array_values(array_unique($flags, SORT_REGULAR)),
            matchedPhrases: $lexicon->matchedPhrases,
            needsCrisisSupport: (bool) $decoded->get('crisis', false) || $lexicon->needsCrisisSupport,
        );
    }

    /**
     * Guarantee the safeguarding line is present, whatever the model produced.
     *
     * Only added when the model did not already say it in its own words, so
     * the student never gets the same lecture twice — that duplication is what
     * makes a reply feel robotic. Crisis guidance is always prepended in full
     * because a life may depend on those exact lines.
     */
    private function withSafeguarding(string $reply, EmotionSignal $signal): string
    {
        if ($signal->needsCrisisSupport) {
            return $this->crisisGuidance()."\n\n".$reply;
        }

        if ($this->isConcerning($signal) && ! $this->alreadyGuidesToAnAdult($reply)) {
            return $this->tellAnAdultGuidance()."\n\n".$reply;
        }

        return $reply;
    }

    private function alreadyGuidesToAnAdult(string $reply): bool
    {
        $lowered = mb_strtolower($reply);

        return str_contains($lowered, 'trusted adult')
            || str_contains($lowered, 'tell a teacher')
            || str_contains($lowered, 'talk to a teacher');
    }

    /**
     * A turn is concerning when the lexicon flagged it, or when the emotion
     * itself is one a school should follow up on.
     */
    private function isConcerning(EmotionSignal $signal): bool
    {
        return $signal->isConcerning((int) config('sentimeter.risk.flag_score'));
    }

    private function crisisGuidance(): string
    {
        return collect([
            'I am really glad you told me, and I am taking this seriously.',
            'What you are describing sounds really heavy, and you should not have to carry it on your own.',
            'Please talk to a trusted adult today — a teacher, a parent, a school counsellor, or your form tutor — and tell them exactly what you just told me.',
            'If you feel you might act on these thoughts, please call emergency services or one of these lines right now: '
                .implode('; ', config('sentimeter.crisis.hotlines')).'.',
        ])->implode(' ');
    }

    private function tellAnAdultGuidance(): string
    {
        return 'I’m really glad you told me — that sounds so unfair, and it’s not your job to fix it. '
            .'Please tell a trusted adult at school about it; you deserve backup. ✦';
    }

    /**
     * A safe, useful reply for when the model cannot be reached.
     */
    private function fallbackReply(EmotionSignal $signal): string
    {
        $agent = (string) config('sentimeter.agent_name', 'Mito');

        if ($signal->needsCrisisSupport) {
            return $this->crisisGuidance()."\n\n"
                .'I am having trouble connecting to my full responses right now, but I am still here and I heard you — '.$agent.' is not going anywhere. ✦';
        }

        if ($this->isConcerning($signal)) {
            return $this->tellAnAdultGuidance()."\n\n"
                .'I am having trouble connecting right now, so I may not reply as thoughtfully as I would like, '
                .'but I did read what you wrote, and it sounded '.$signal->emotion->label().'. I am really glad you told me. ✦';
        }

        return 'Hey, I am '.$agent.' ✦ I read what you said, and I want to give you a proper answer, but I am having trouble connecting right now. '
            .'Could you tell me a bit more about what happened — I am listening?';
    }
}
