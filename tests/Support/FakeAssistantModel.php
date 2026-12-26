<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Assistant\AssistantModel;
use App\Domain\Assistant\AssistantUnavailable;
use RuntimeException;

/**
 * Stands in for Claude in tests: hands back the replies it was given, in order, and keeps every
 * request it got.
 */
final class FakeAssistantModel implements AssistantModel
{
    /** @var list<array{system: array, messages: array, tools: array}> */
    public array $requests = [];

    /** @var list<array<string, mixed>|AssistantUnavailable> */
    private array $replies = [];

    /** A reply: its content blocks and why it stopped. */
    public function willReply(array $content, string $stopReason = 'end_turn'): self
    {
        $this->replies[] = [
            'content' => $content,
            'stop_reason' => $stopReason,
            'model' => 'claude-opus-5-5',
            'usage' => ['input_tokens' => 100, 'output_tokens' => 20, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0],
            'refusal' => $stopReason === 'refusal' ? 'cyber' : null,
        ];

        return $this;
    }

    public function willFail(string $message): self
    {
        $this->replies[] = new AssistantUnavailable($message);

        return $this;
    }

    public function reply(array $system, array $messages, array $tools): array
    {
        // What the SDK would send: the request as JSON.
        $this->requests[] = ['system' => $system, 'messages' => $messages, 'tools' => $tools, 'json' => json_encode($messages)];
        $reply = array_shift($this->replies) ?? throw new RuntimeException('The fake assistant has no more replies.');
        if ($reply instanceof AssistantUnavailable) {
            throw $reply;
        }

        return $reply;
    }

    /** @return array{type: string, id: string, name: string, input: array<string, mixed>} */
    public static function call(string $id, string $name, array $input = []): array
    {
        return ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input, 'caller' => null];
    }

    /** @return array{type: string, text: string, citations: null} */
    public static function text(string $text): array
    {
        return ['type' => 'text', 'text' => $text, 'citations' => null];
    }

    /** @return array{type: string, thinking: string, signature: string} */
    public static function thinking(): array
    {
        return ['type' => 'thinking', 'thinking' => '', 'signature' => 'EqQBCkYIBxgCKkDsig/+exact=='];
    }
}
