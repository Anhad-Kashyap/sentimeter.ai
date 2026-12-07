<?php

namespace App\Services\Ai;

use RuntimeException;

/**
 * Thrown when the model gateway cannot produce an answer.
 *
 * Carries the reason so callers can decide whether to fall back to a local
 * heuristic instead of failing the student's turn outright.
 */
class AiGatewayException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly array $attemptedModels = [],
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function notConfigured(): self
    {
        return new self(
            'No AI gateway API key is configured. Set SENTIMETER_AI_API_KEY in your .env file.',
        );
    }

    public static function allModelsFailed(array $attemptedModels, ?\Throwable $previous = null): self
    {
        return new self(
            'Every configured model failed: '.implode(', ', $attemptedModels).'.',
            $attemptedModels,
            0,
            $previous,
        );
    }
}
