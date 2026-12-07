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
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->text('content');

            // Voice turns are transcribed in the browser; keep the provenance
            // and the recogniser confidence so low-confidence speech can be
            // weighted down during analysis.
            $table->boolean('is_voice')->default(false);
            $table->decimal('voice_confidence', 5, 4)->nullable();
            $table->string('voice_locale', 20)->nullable();

            // Real-time read used to shape the AI's next reply, not the report.
            $table->string('emotion')->nullable();
            $table->unsignedTinyInteger('risk_score')->nullable();
            $table->json('risk_flags')->nullable();

            $table->timestamps();

            // Every read of a thread is "oldest message in this conversation".
            $table->index(['conversation_id', 'id']);
            // Finding which students have produced concerning messages.
            $table->index(['role', 'risk_score']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
