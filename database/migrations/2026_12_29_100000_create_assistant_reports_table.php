<?php

declare(strict_types=1);

use App\Support\AccessControl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The assistant's ready-made reports: questions an admin writes once ("Last month's financial
 * report") and anyone runs from the Assistant page with one click. Starts with a few, and
 * gives the starter roles that already exist the new permission their definition includes.
 */
return new class extends Migration
{
    private const PERMISSION = 'assistant_reports.manage';

    public function up(): void
    {
        Schema::create('assistant_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->text('prompt');
            // Off: only platform staff see it (e.g. a report across every operator).
            $table->boolean('for_operators')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('assistant_reports')->insert(array_map(fn (array $report, int $i): array => $report + [
            'is_active' => true,
            'sort_order' => $i + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::starters(), array_keys(self::starters())));

        AccessControl::sync();
        foreach (AccessControl::starterRoles() as $name => ['permissions' => $permissions]) {
            $role = Role::query()->where('name', $name)->where('guard_name', 'web')->first();
            if ($role instanceof Role && in_array(self::PERMISSION, $permissions, true)) {
                $role->givePermissionTo(self::PERMISSION);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_reports');
        Permission::query()->where('name', self::PERMISSION)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @return list<array{name: string, description: string, prompt: string, for_operators: bool}> */
    private static function starters(): array
    {
        return [
            [
                'name' => "Last month's financial report",
                'description' => 'Stake, wins, GGR and RTP per currency, the top games, and how it compares with the month before.',
                'prompt' => "Write a financial bulletin for last month (the whole previous calendar month, UTC).\n"
                    ."1. Per currency: bets, stake, wins, GGR and RTP.\n"
                    ."2. The same figures for the month before it, and the change in GGR per currency.\n"
                    ."3. The five games with the highest GGR, per currency.\n"
                    ."4. Any game whose RTP was more than 2 points away from its target.\n"
                    .'End with up to three short points on what stands out.',
                'for_operators' => true,
            ],
            [
                'name' => "Yesterday's summary",
                'description' => "Yesterday's bets, stake, wins and GGR per currency, against the same day a week before.",
                'prompt' => "Summarise yesterday (UTC): per currency, the bets, stake, wins, GGR and RTP, and the biggest multiplier won.\n"
                    .'Compare each figure with the same weekday one week earlier.',
                'for_operators' => true,
            ],
            [
                'name' => 'Weekly RTP check',
                'description' => 'Games furthest from their target RTP over the last seven full days.',
                'prompt' => "Over the last seven full days (UTC, not counting today), which games were furthest from their target RTP?\n"
                    .'For each: the target, the actual RTP, the difference in points and how many bets it took. Say whether a game took too few bets for its RTP to mean much yet.',
                'for_operators' => true,
            ],
            [
                'name' => 'Wallet health check',
                'description' => 'Unconfirmed win credits, credits the wallet gave up on, and ledger differences.',
                'prompt' => "Check the wallet's health: how many win credits are still unconfirmed, how many the wallet gave up on, and whether any wins have no credit at all.\n"
                    .'Then the wallet reconciliation for the last seven days: any difference between the ledger and the bets, per currency. Say plainly if everything matches.',
                'for_operators' => true,
            ],
            [
                'name' => 'Panel changes this week',
                'description' => 'What was changed in the panel over the last seven days, from the audit log.',
                'prompt' => 'From the audit log, what changed in the panel over the last seven days? Group the changes by kind, name the operators, games and settings that changed, and point out anything unusual.',
                'for_operators' => false,
            ],
        ];
    }
};
