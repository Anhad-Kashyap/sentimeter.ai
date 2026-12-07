<?php

namespace App\Enums;

/**
 * Who may sign in and what they may see.
 *
 * Students chat with the AI. Teachers are the only accounts that hold the
 * review dashboard, and they are the alerting audience for risk reports.
 * Admins are seeded staff accounts with the same review access as teachers.
 */
enum UserRole: string
{
    case Student = 'student';
    case Teacher = 'teacher';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student',
            self::Teacher => 'Teacher',
            self::Admin => 'Admin',
        };
    }

    public function canReviewChats(): bool
    {
        return $this === self::Teacher || $this === self::Admin;
    }

    /**
     * Roles a visitor may pick on the public registration form.
     *
     * @return list<self>
     */
    public static function registrable(): array
    {
        return [self::Student, self::Teacher];
    }
}
