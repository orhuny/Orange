<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One chat between a panel user and the assistant. Only its owner ever sees it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $status
 * @property int $steps
 * @property string|null $error
 */
class Conversation extends Model
{
    public const IDLE = 'idle';

    public const WORKING = 'working';

    public const FAILED = 'failed';

    protected $table = 'assistant_conversations';

    protected $fillable = ['user_id', 'title', 'status', 'steps', 'error'];

    protected $attributes = ['status' => self::IDLE, 'steps' => 0];

    protected function casts(): array
    {
        return ['steps' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function isWorking(): bool
    {
        return $this->status === self::WORKING;
    }
}
