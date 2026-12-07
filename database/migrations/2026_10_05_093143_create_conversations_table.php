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
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title')->default('New conversation');
            $table->string('status')->default('active');
            $table->string('trigger')->nullable();
            $table->unsignedSmallInteger('message_count')->default(0);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('idle_since')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();

            // "Which open chats have gone quiet, oldest first?"
            $table->index(['status', 'last_message_at']);
            // A student's chat list, newest activity first.
            $table->index(['user_id', 'last_message_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
