<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->seedStaff();
        $this->seedAdmin();
        $this->seedStudents();
    }

    /**
     * Teachers are the default review role, so one is always created
     * to make the dashboard reachable on a fresh install.
     */
    private function seedStaff(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'teacher@school.test'],
            [
                'name' => 'Priya Raman',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'role' => UserRole::Teacher->value,
                'school_name' => 'Riverside High School',
                'subject' => 'Pastoral care',
            ],
        );
    }

    /**
     * Seeded admin with full review access. Never self-registrable.
     */
    private function seedAdmin(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@school.test'],
            [
                'name' => 'School Admin',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'role' => UserRole::Admin->value,
                'school_name' => 'Riverside High School',
                'subject' => null,
            ],
        );
    }

    /**
     * A handful of students so the review queue and the class filters have
     * something to show.
     */
    private function seedStudents(): void
    {
        User::factory()
            ->count(8)
            ->students()
            ->create(['school_name' => 'Riverside High School']);
    }
}
