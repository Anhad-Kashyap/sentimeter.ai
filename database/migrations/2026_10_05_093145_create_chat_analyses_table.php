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
        Schema::create('chat_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('pending');

            // Emotion picture. `emotions` is a label => 0-100 map covering every
            // Emotion case so the dashboard can always draw the full spectrum.
            $table->json('emotions');
            $table->string('dominant_emotion');
            $table->unsignedTinyInteger('dominant_emotion_score')->default(0);
            $table->json('emotion_timeline');

            // Bullying picture.
            $table->boolean('bully_detected')->default(false);
            $table->unsignedTinyInteger('bully_score')->default(0);
            $table->string('risk_level')->default('low');
            $table->json('bully_categories');
            $table->json('key_quotes');

            $table->text('summary');
            $table->json('recommendations');

            $table->string('model_used')->nullable();
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamp('report_emailed_at')->nullable();
            $table->json('report_recipients')->nullable();

            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('teacher_note')->nullable();

            $table->timestamps();

            // "Unanalysed chats, oldest first" and "skip what is already done".
            $table->index(['status', 'conversation_id']);
            // The review queue: highest risk first, then most recent.
            $table->index(['risk_level', 'bully_score']);
            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_analyses');
    }
};
