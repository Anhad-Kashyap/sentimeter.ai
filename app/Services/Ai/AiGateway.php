<?php

namespace App\Services\Ai;

/**
 * Boundary for the chat model.
 *
 * Depends on this interface rather than a concrete HTTP client so tests can
 * swap in a fake, and so the gateway can be pointed at any OpenRouter-compatible
 * provider (xkiro, a self-hosted router, and so on) without touching callers.
 */
interface AiGateway
{
    /**
     * Run a chat completion and return the assistant's reply.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array{json?: bool, temperature?: float, max_tokens?: int}  $options
     *
     * @throws AiGatewayException when no configured model could answer.
     */
    public function complete(array $messages, array $options = []): AiGatewayResponse;
}
