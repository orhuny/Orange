<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The admin assistant's chats. Each message keeps the exact content blocks Claude sent or was
 * sent, so a conversation is replayed to it byte for byte on the next question.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            // idle: waiting for a question; working: answering one; failed: the last answer broke off.
            $table->string('status', 16)->default('idle');
            // Calls to Claude made for the question being answered.
            $table->unsignedSmallInteger('steps')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('assistant_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('assistant_conversations')->cascadeOnDelete();
            // user (a question or lookup results) or assistant.
            $table->string('role', 16);
            // The API's content blocks, as sent or received.
            $table->json('content');
            // kind (question, tool_results, reply), the question as typed, usage, model, stop reason.
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_messages');
        Schema::dropIfExists('assistant_conversations');
    }
};
