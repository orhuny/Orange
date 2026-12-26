<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use App\Domain\Operator\Models\Operator;
use App\Models\User;

/**
 * The operators (Operators > Operators): name, slug and status, nothing secret. An operator's
 * own staff see only their operator.
 */
final class OperatorList extends Tool
{
    public function name(): string
    {
        return 'list_operators';
    }

    public function permission(): string
    {
        return 'operators.view';
    }

    protected function description(): string
    {
        return 'The operators (the casinos that offer the games): name, slug, status (active, suspended or disabled) and the day they were added. Use it to find the exact operator name for the other lookups.';
    }

    protected function properties(): array
    {
        return [];
    }

    public function run(array $input, User $user): array
    {
        $operators = Operator::query()
            ->when($user->operator_id !== null, fn ($q) => $q->whereKey($user->operator_id))
            ->orderBy('name')
            ->limit(self::maxRows())
            ->get();

        return ['operators' => $operators->map(fn (Operator $o): array => [
            'name' => $o->name,
            'slug' => $o->slug,
            'status' => self::enumValue($o->getAttribute('status')),
            'added' => self::date($o->created_at),
        ])->values()->all()];
    }

    public function label(array $input): string
    {
        return 'Operators';
    }
}
