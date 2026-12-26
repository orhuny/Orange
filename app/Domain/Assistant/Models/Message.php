<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One turn of a conversation, with the API's content blocks exactly as sent or received:
 * Claude's thinking blocks must go back to it unchanged.
 *
 * meta.kind: question (what the user typed, in meta.question), tool_results (what the lookups
 * returned), reply (Claude's turn).
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $role
 * @property list<array<string, mixed>> $content
 * @property array<string, mixed>|null $meta
 */
class Message extends Model
{
    public const QUESTION = 'question';

    public const TOOL_RESULTS = 'tool_results';

    public const REPLY = 'reply';

    public const UPDATED_AT = null;

    protected $table = 'assistant_messages';

    protected $fillable = ['conversation_id', 'role', 'content', 'meta'];

    protected function casts(): array
    {
        return ['content' => 'array', 'meta' => 'array'];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function kind(): string
    {
        return (string) ($this->meta['kind'] ?? '');
    }

    /** The turn as the API takes it. */
    public function toApi(): array
    {
        return ['role' => $this->role, 'content' => $this->content];
    }
}
