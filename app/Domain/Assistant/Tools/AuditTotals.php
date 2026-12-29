<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use App\Domain\Reporting\ReportPeriod;
use App\Filament\Resources\AuditLogResource;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How much happened in the audit log (Administration > Audit log), counted: never who did it,
 * and the names of what changed only where they name no person (games, operators, roles…).
 */
final class AuditTotals extends Tool
{
    private const GROUPS = ['action', 'target_type', 'day'];

    /** Targets whose labels name a thing, not a person (users are labelled by e-mail). */
    private const NAMED_TARGETS = ['Operator', 'Game', 'Game limit', 'Operator game', 'Operator game limit', 'Game category', 'Role', 'Rng seed', 'Webhook', 'Report', 'Assistant report'];

    public function name(): string
    {
        return 'audit_totals';
    }

    public function permission(): string
    {
        return 'audit.view';
    }

    protected function description(): string
    {
        $actions = implode(', ', array_keys(AuditLogResource::ACTIONS));

        return <<<TEXT
            Counts of audit log entries (what was changed in the panel, sign-ins, exports and downloads) in the period, by UTC day.
            Actions: {$actions}. Target types are what was changed, e.g. Game, Game limit, Operator, User, Role.
            Who did what is never given here: for that, point the user to Administration > Audit log.
            changed_targets lists the games, operators, roles and similar things changed most often (never users).
            TEXT;
    }

    protected function properties(): array
    {
        return [
            'group_by' => ['type' => 'string', 'enum' => self::GROUPS, 'description' => 'How to split the counts. Default: action.'],
            ...self::periodProperties(),
            'action' => ['type' => 'string', 'description' => 'Only this action, e.g. updated.'],
            'target_type' => ['type' => 'string', 'description' => 'Only this target type, e.g. Game.'],
        ];
    }

    public function run(array $input, User $user): array
    {
        $group = self::choice($input['group_by'] ?? null, self::GROUPS, 'action', 'group_by');
        $period = self::period($input);
        $action = self::text($input['action'] ?? null);
        $type = self::text($input['target_type'] ?? null);

        $base = fn (): Builder => DB::table('audit_logs')
            ->where('created_at', '>=', $period->start())
            ->where('created_at', '<', $period->end())
            ->when($action, fn (Builder $q, string $a) => $q->where('action', $a))
            ->when($type, fn (Builder $q, string $t) => $q->where('target_type', $t))
            // Operator users' own entries only (they can't hold audit.view today; kept in case).
            ->when($user->operator_id !== null, fn (Builder $q) => $q->where('operator_id', $user->operator_id));

        $column = match ($group) {
            'day' => ReportPeriod::bucketSql('created_at', 'day'),
            'target_type' => "coalesce(target_type, '(none)')",
            default => 'action',
        };

        $counts = $base()
            ->selectRaw("{$column} as k, count(*) as entries")
            ->groupByRaw($column)
            ->orderByRaw($group === 'day' ? 'k asc' : 'entries desc')
            ->limit(self::maxRows())
            ->get()
            ->map(fn (object $r): array => [$group => (string) $r->k, 'entries' => (int) $r->entries])
            ->all();

        $targets = $base()
            ->whereIn('target_type', self::NAMED_TARGETS)
            ->whereNotNull('target_label')
            ->selectRaw('target_type, target_label, count(*) as entries')
            ->groupBy('target_type', 'target_label')
            ->orderByDesc('entries')
            ->limit(20)
            ->get()
            ->map(fn (object $r): array => ['type' => (string) $r->target_type, 'name' => (string) $r->target_label, 'entries' => (int) $r->entries])
            ->all();

        return [
            'period' => self::periodOut($period),
            'filters' => array_filter(['action' => $action, 'target_type' => $type]),
            'entries_in_all' => $base()->count(),
            'group_by' => $group,
            'counts' => $counts,
            'changed_targets' => $targets,
        ];
    }

    public function label(array $input): string
    {
        return 'Audit log counts, '.self::periodLabel($input);
    }
}
