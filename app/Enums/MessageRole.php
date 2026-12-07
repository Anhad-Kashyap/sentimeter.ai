<?php

namespace App\Enums;

/**
 * Author of a single chat message.
 */
enum MessageRole: string
{
    case Student = 'student';
    case Assistant = 'assistant';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student',
            self::Assistant => 'Assistant',
            self::System => 'System',
        };
    }

    /**
     * Whether this role is written by the student, and therefore analysable.
     */
    public function isStudentAuthored(): bool
    {
        return $this === self::Student;
    }
}
