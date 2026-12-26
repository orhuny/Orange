<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

/**
 * What writes the assistant's replies: Claude in production (ClaudeAssistantModel), a fake in
 * tests. Everything in and out is in the API's own wire format (snake_case arrays), so a
 * conversation can be stored and sent back unchanged.
 */
interface AssistantModel
{
    /**
     * One reply to the conversation so far.
     *
     * @param  list<array<string, mixed>>  $system  system prompt text blocks
     * @param  list<array<string, mixed>>  $messages  the conversation, oldest first
     * @param  list<array<string, mixed>>  $tools  the lookups Claude may call
     * @return array{content: list<array<string, mixed>>, stop_reason: string|null, model: string, usage: array<string, int|null>, refusal: string|null}
     *
     * @throws AssistantUnavailable when no reply could be had
     */
    public function reply(array $system, array $messages, array $tools): array;
}
