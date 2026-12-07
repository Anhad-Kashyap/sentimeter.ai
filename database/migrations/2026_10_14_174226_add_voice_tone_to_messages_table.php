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
        Schema::table('messages', function (Blueprint $table) {
            // How the student sounded, measured in the browser while they
            // spoke (loudness, pitch, pace, pauses), and the emotion that tone
            // suggests. Kept apart from `emotion`, which is read from the words.
            $table->json('voice_features')->nullable()->after('voice_audio_size');
            $table->string('voice_emotion')->nullable()->after('voice_features');
            $table->unsignedTinyInteger('voice_emotion_score')->nullable()->after('voice_emotion');
            $table->json('voice_cues')->nullable()->after('voice_emotion_score');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['voice_features', 'voice_emotion', 'voice_emotion_score', 'voice_cues']);
        });
    }
};
