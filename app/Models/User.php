<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'email',
    'password',
    'role',
    'school_name',
    'grade_level',
    'section',
    'subject',
    'guardian_email',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role' => UserRole::Student->value,
    ];

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function chatAnalyses(): HasMany
    {
        return $this->hasMany(ChatAnalysis::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_analysis_email_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    #[Scope]
    protected function students(Builder $query): Builder
    {
        return $query->where('role', UserRole::Student);
    }

    #[Scope]
    protected function teachers(Builder $query): Builder
    {
        return $query->where('role', UserRole::Teacher);
    }

    #[Scope]
    protected function admins(Builder $query): Builder
    {
        return $query->where('role', UserRole::Admin);
    }

    public function isStudent(): bool
    {
        return $this->role === UserRole::Student;
    }

    public function isTeacher(): bool
    {
        return $this->role === UserRole::Teacher;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function canReviewChats(): bool
    {
        return $this->role->canReviewChats();
    }

    /**
     * "Class 10B" style label for tables and report headers.
     */
    public function classLabel(): string
    {
        return collect([$this->grade_level, $this->section])
            ->filter()
            ->implode(' ');
    }
}
