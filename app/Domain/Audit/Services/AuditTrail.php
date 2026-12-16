<?php

declare(strict_types=1);

namespace App\Domain\Audit\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Writes and checks the audit log (audit_logs): who changed what in the panel, and who
 * signed in.
 *
 * Tamper-evident: each entry stores the hash of the one before it and its own hash over
 * both, so changing, removing or inserting an entry anywhere but at the end breaks the
 * chain from there on, which verify() finds. Entries are written one at a time (an
 * advisory lock on Postgres) so the chain never forks.
 */
final class AuditTrail
{
    /** The prev_hash of the first entry. */
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Postgres advisory lock key that serialises writers ("audit" in ASCII). */
    private const LOCK = 6_386_017_620;

    /** Values never written down, only that they changed. */
    private const SECRET = ['password', 'remember_token', 'secret_key', 'secret_hash', 'token_hash', 'two_factor_secret', 'two_factor_recovery_codes'];

    /** Bookkeeping an edit of nothing else isn't worth an entry for. */
    private const NOISE = ['updated_at', 'created_at', 'remember_token', 'last_used_at'];

    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param  array<string, mixed>|null  $changes
     * @param  array{type: string, id: string|null, label: string|null}|null  $target  for a target that isn't a model
     */
    public function record(string $action, ?Model $model = null, ?array $changes = null, ?User $actor = null, ?string $actorName = null, ?array $target = null): void
    {
        $user = auth()->user();
        $actor ??= $user instanceof User ? $user : null;
        $request = app()->runningInConsole() ? null : request();

        $row = [
            // guest: someone not signed in, named by what they typed (a failed sign-in).
            'actor_type' => $actor !== null ? 'user' : ($actorName !== null ? 'guest' : 'system'),
            'actor_id' => $actor?->getKey(),
            'actor_name' => $actor !== null ? (string) $actor->getAttribute('email') : $actorName,
            'operator_id' => $actor?->getAttribute('operator_id'),
            'action' => $action,
            'target_type' => $model !== null ? self::typeOf($model) : ($target['type'] ?? null),
            'target_id' => $model !== null ? (string) $model->getKey() : ($target['id'] ?? null),
            'target_label' => $model !== null ? self::labelOf($model) : ($target['label'] ?? null),
            'changes' => $changes === null ? null : json_encode(self::sorted($changes), self::JSON),
            'ip' => $request?->ip(),
            'user_agent' => $request?->userAgent() !== null ? Str::limit((string) $request->userAgent(), 500, '') : null,
            // With its offset: Postgres then stores the same instant whatever the session's zone.
            'created_at' => Carbon::now('UTC')->format('Y-m-d H:i:s.uP'),
        ];

        DB::transaction(function () use ($row): void {
            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::select('select pg_advisory_xact_lock(?)', [self::LOCK]);
            }
            $row['prev_hash'] = (string) (DB::table('audit_logs')->orderByDesc('id')->value('hash') ?? self::GENESIS);
            $row['hash'] = self::hash($row);
            DB::table('audit_logs')->insert($row);
        });
    }

    /** A model was created, changed, deleted or restored by someone signed in to the panel. */
    public function recordModel(string $action, Model $model): void
    {
        $changes = match ($action) {
            'created' => ['after' => $this->values($model, $model->getAttributes())],
            'deleted', 'force_deleted' => ['before' => $this->values($model, $model->getRawOriginal())],
            'updated' => $this->diff($model),
            default => null,
        };
        if ($action === 'updated' && $changes === []) {
            return;
        }

        $this->record($action, $model, $changes);
    }

    /**
     * A user's roles or a role's permissions changed. The panel saves these through the
     * relationship, which fires no model event, so its pages report them here.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public function recordAccess(Model $model, string $what, array $before, array $after): void
    {
        sort($before);
        sort($after);
        if ($before === $after) {
            return;
        }

        $this->record('access_changed', $model, [$what => [
            'added' => array_values(array_diff($after, $before)),
            'removed' => array_values(array_diff($before, $after)),
            'now' => $after,
        ]]);
    }

    /**
     * The names along one of a model's relations (a user's roles, a role's permissions).
     *
     * @return list<string>
     */
    public static function namesOf(Model $model, string $relation): array
    {
        $related = $model->{$relation}();

        return $related instanceof Relation ? array_values(array_map('strval', $related->pluck('name')->all())) : [];
    }

    /**
     * Walks the whole chain. Returns how many entries were checked and the first one that
     * doesn't fit, if any.
     *
     * @return array{checked: int, broken_at: int|null, reason: string|null}
     */
    public function verify(): array
    {
        $expected = self::GENESIS;
        $checked = 0;

        foreach (DB::table('audit_logs')->lazyById(500) as $entry) {
            $row = (array) $entry;
            if ($row['prev_hash'] !== $expected) {
                return ['checked' => $checked, 'broken_at' => (int) $row['id'], 'reason' => 'it does not follow the entry before it (one was removed, inserted or changed)'];
            }
            if (! hash_equals((string) $row['hash'], self::hash($row))) {
                return ['checked' => $checked, 'broken_at' => (int) $row['id'], 'reason' => 'its contents no longer match its hash (it was changed)'];
            }
            $expected = (string) $row['hash'];
            $checked++;
        }

        return ['checked' => $checked, 'broken_at' => null, 'reason' => null];
    }

    /**
     * The entry's hash: over the previous hash and the entry's fields in a fixed form, so
     * the value read back from the database hashes the same as the one written.
     *
     * @param  array<string, mixed>  $row
     */
    public static function hash(array $row): string
    {
        $text = fn (mixed $v): ?string => $v === null ? null : (string) $v;

        return hash('sha256', $row['prev_hash']."\n".json_encode([
            'actor_type' => $text($row['actor_type']),
            'actor_id' => $text($row['actor_id']),
            'actor_name' => $text($row['actor_name']),
            'operator_id' => $text($row['operator_id']),
            'action' => $text($row['action']),
            'target_type' => $text($row['target_type']),
            'target_id' => $text($row['target_id']),
            'target_label' => $text($row['target_label']),
            'changes' => $text($row['changes']),
            'ip' => $text($row['ip']),
            'user_agent' => $text($row['user_agent']),
            'created_at' => Carbon::parse((string) $row['created_at'])->utc()->format('Y-m-d H:i:s.u'),
        ], self::JSON));
    }

    /** "Operator", "Game limit", "Role"… */
    public static function typeOf(Model $model): string
    {
        return Str::of(class_basename($model))->snake(' ')->ucfirst()->toString();
    }

    public static function labelOf(Model $model): string
    {
        foreach (['email', 'name', 'slug', 'code', 'key_id', 'external_player_id', 'event'] as $attribute) {
            $value = $model->getAttribute($attribute);
            if (is_string($value) && $value !== '') {
                return Str::limit($value, 250, '');
            }
        }
        if ($model->getAttribute('currency') !== null) {
            return '#'.$model->getKey().' '.$model->getAttribute('currency');
        }

        return '#'.$model->getKey();
    }

    /**
     * {field: {before, after}} for what an update changed, secrets masked, bookkeeping left out.
     *
     * @return array<string, array{before: mixed, after: mixed}>
     */
    private function diff(Model $model): array
    {
        $diff = [];
        foreach (array_keys($model->getChanges()) as $field) {
            if (in_array($field, self::NOISE, true)) {
                continue;
            }
            $secret = $this->isSecret($model, $field);
            $diff[$field] = [
                'before' => $secret ? '[hidden]' : self::readable($model->getRawOriginal($field)),
                'after' => $secret ? '[changed]' : self::readable($model->getAttributes()[$field] ?? null),
            ];
        }

        return $diff;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function values(Model $model, array $attributes): array
    {
        $values = [];
        foreach ($attributes as $field => $value) {
            if (in_array($field, ['created_at', 'updated_at'], true)) {
                continue;
            }
            $values[$field] = $this->isSecret($model, $field) ? '[hidden]' : self::readable($value);
        }

        return $values;
    }

    private function isSecret(Model $model, string $field): bool
    {
        return in_array($field, self::SECRET, true) || in_array($field, $model->getHidden(), true);
    }

    /** A JSON column as its structure, so an edit inside it reads as one; enums as their value. */
    private static function readable(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->utc()->format('Y-m-d H:i:s');
        }
        if (is_string($value) && ($value[0] ?? '') !== '' && in_array($value[0], ['{', '['], true)) {
            $decoded = json_decode($value, true);

            return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
        }

        return is_scalar($value) || $value === null || is_array($value) ? $value : (string) json_encode($value);
    }

    /**
     * Object keys sorted at every level: the same change always encodes the same way.
     *
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sorted(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $v): mixed => is_array($v) ? self::sorted($v) : $v, $value);
    }
}
