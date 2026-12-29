<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A ready-made report: a question an admin writes once, which anyone runs from the Assistant
 * page with one click. Its prompt is asked word for word, so "last month" is worked out from
 * when it runs.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string $prompt
 * @property bool $for_operators
 * @property bool $is_active
 * @property int $sort_order
 */
class AssistantReport extends Model
{
    protected $table = 'assistant_reports';

    protected $fillable = ['name', 'description', 'prompt', 'for_operators', 'is_active', 'sort_order'];

    protected $attributes = ['for_operators' => true, 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['for_operators' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * The reports a user may run: shown ones, and for operator staff only those meant for them.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query
            ->where('is_active', true)
            ->when($user->operator_id !== null, fn (Builder $q) => $q->where('for_operators', true))
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
