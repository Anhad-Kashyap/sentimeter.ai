<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('student')->after('password');
            $table->string('school_name')->nullable()->after('role');
            $table->string('grade_level')->nullable()->after('school_name');
            $table->string('section')->nullable()->after('grade_level');
            $table->string('subject')->nullable()->after('section');
            $table->string('guardian_email')->nullable()->after('subject');
            $table->timestamp('last_seen_at')->nullable()->after('guardian_email');
            $table->timestamp('last_analysis_email_at')->nullable()->after('last_seen_at');

            // The teacher review dashboard filters by role, then orders by risk.
            $table->index(['role', 'last_analysis_email_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'last_analysis_email_at']);

            $table->dropColumn([
                'role',
                'school_name',
                'grade_level',
                'section',
                'subject',
                'guardian_email',
                'last_seen_at',
                'last_analysis_email_at',
            ]);
        });
    }
};
