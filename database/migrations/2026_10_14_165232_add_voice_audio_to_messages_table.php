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
            // Student microphone recording, stored so teachers/admins can
            // listen back during review. Null when the turn was typed or when
            // the browser could not capture audio.
            $table->string('voice_audio_path')->nullable()->after('voice_locale');
            $table->string('voice_audio_mime', 100)->nullable()->after('voice_audio_path');
            $table->unsignedInteger('voice_audio_size')->nullable()->after('voice_audio_mime');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['voice_audio_path', 'voice_audio_mime', 'voice_audio_size']);
        });
    }
};
