<?php

namespace App\Services\Ai;

/**
 * A completed model reply, with the identity of the model that produced it.
 *
 * The resolved model matters because the configured model id may not be the one
 * that answered: the gateway walks a fallback list when a model is unavailable.
 */
final readonly class AiGatewayResponse
{
    public function __construct(
        public string $content,
        public string $model,
        public int $promptTokens = 0,
        public int $completionTokens = 0,
        public bool $usedFallback = false,
    ) {}

    /**
     * @return array<string, int>
     */
    public function usage(): array
    {
        return [
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
        ];
    }
}
