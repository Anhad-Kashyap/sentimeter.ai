<?php

namespace Tests;

use App\Enums\BullyCategory;
use App\Enums\Emotion;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiGatewayException;
use App\Services\Ai\AiGatewayResponse;

/**
 * A scripted {@see AiGateway} for tests.
 *
 * Distinguishes the two kinds of prompt this app sends — the chat turn, which
 * wants prose, and the structured emotion or analysis prompt, which wants JSON —
 * by looking for the JSON instructions in the prompt itself. A test therefore
 * only has to say what the model "says", not which call it belongs to.
 *
 * Scripted replies are consumed in the order they were queued within each kind,
 * so a test can describe a sequence of turns.
 */
class FakeAiGateway implements AiGateway
{
    /**
     * @var array{chat: list<string>, json: list<string>}
     */
    private array $script = ['chat' => [], 'json' => []];

    private ?AiGatewayException $failure = null;

    /**
     * Every prompt this gateway was asked, for assertions about what was sent.
     *
     * @var list<array{role: string, content: string}>
     */
    private array $prompts = [];

    /**
     * The model ids reported back, in call order.
     *
     * @var list<string>
     */
    private array $models = [];

    public function queueChatReply(string $content): self
    {
        $this->script['chat'][] = $content;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function queueStructuredReply(array $payload, string $model = 'qwen/test-model'): self
    {
        $this->script['json'][] = json_encode($payload, JSON_THROW_ON_ERROR);
        $this->models[] = $model;

        return $this;
    }

    public function failWith(AiGatewayException $exception): self
    {
        $this->failure = $exception;

        return $this;
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    public function complete(array $messages, array $options = []): AiGatewayResponse
    {
        $this->prompts[] = $messages;

        if ($this->failure instanceof AiGatewayException) {
            throw $this->failure;
        }

        $kind = $this->expectsJson($messages) ? 'json' : 'chat';

        // An unscripted prompt still has to return something the parser can use,
        // so each kind has a safe default rather than an exception.
        $content = array_shift($this->script[$kind]) ?? $this->defaultFor($kind);

        return new AiGatewayResponse(
            content: $content,
            model: $kind === 'json' ? ($this->models[array_key_last($this->models)] ?? 'qwen/test-model') : 'qwen/test-chat',
        );
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    private function expectsJson(array $messages): bool
    {
        foreach ($messages as $message) {
            if (str_contains($message['content'], 'single raw JSON object')) {
                return true;
            }
        }

        return false;
    }

    private function defaultFor(string $kind): string
    {
        if ($kind === 'json') {
            return json_encode(self::emotionPayload(), JSON_THROW_ON_ERROR);
        }

        return 'I am here and I am listening.';
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    public function prompts(): array
    {
        return $this->prompts;
    }

    /**
     * The full text of the most recent call, with every message concatenated.
     */
    public function lastPrompt(): string
    {
        $last = end($this->prompts);

        if ($last === false) {
            return '';
        }

        return implode("\n", array_map(
            static fn (array $message): string => $message['role'].': '.$message['content'],
            $last,
        ));
    }

    public function promptCount(): int
    {
        return count($this->prompts);
    }

    public function lastModel(): ?string
    {
        return $this->models === [] ? null : $this->models[array_key_last($this->models)];
    }

    /**
     * A well-formed analysis payload, so a test only states the field it cares
     * about.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function analysisPayload(array $overrides = []): array
    {
        return array_replace([
            'summary' => 'The student described a difficult week at school and sounded low.',
            'emotions' => array_merge(array_fill_keys(Emotion::values(), 5), [Emotion::Sadness->value => 70]),
            'dominant_emotion' => Emotion::Sadness->value,
            'emotion_timeline' => [],
            'bully_detected' => false,
            'bully_score' => 12,
            'bully_categories' => [],
            'key_quotes' => [],
            'recommendations' => ['Check in with the student this week.'],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function emotionPayload(array $overrides = []): array
    {
        return array_replace([
            'emotion' => Emotion::Neutral->value,
            'emotion_score' => 30,
            'bully_score' => 0,
            'bully_categories' => [],
            'crisis' => false,
        ], $overrides);
    }

    /**
     * @return list<string>
     */
    public static function categoryValues(): array
    {
        return BullyCategory::values();
    }
}
