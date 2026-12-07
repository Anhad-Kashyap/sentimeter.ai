<?php

namespace App\Services\Chat;

use App\Models\Message;

/**
 * What one exchange with the student produced.
 */
final readonly class AgentTurn
{
    public function __construct(
        public Message $studentMessage,
        public Message $assistantMessage,
        public EmotionSignal $signal,
        public bool $usedFallback = false,
    ) {}

    public function emotionLabel(): string
    {
        return $this->signal->emotion->label();
    }
}
