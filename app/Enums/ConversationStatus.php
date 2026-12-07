<?php

namespace App\Enums;

/**
 * Lifecycle of a chat thread.
 */
enum ConversationStatus: string
{
    case Active = 'active';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Closed => 'Closed',
        };
    }
}
