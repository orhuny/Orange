<?php

declare(strict_types=1);

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Services\AuditTrail;
use App\Domain\Operator\Models\Operator;
use App\Filament\Pages\Reports\FinancialReportPage;
use App\Filament\Resources\AuditLogResource\Pages\ListAuditLogs;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

function auditAdmin(): User
{
    return User::factory()->withRole(AccessControl::SUPER_ADMIN)->create(['email' => 'boss@orange.local']);
}

it('records what a panel user changes, secrets masked', function (): void {
    actingAs(auditAdmin());

    $operator = Operator::factory()->create(['name' => 'Acme', 'secret_key' => 'super-secret-value']);
    $operator->update(['name' => 'Acme Casino']);
    $operator->update(['secret_key' => 'another-secret']);
    $operator->delete();

    $entries = AuditLog::query()->where('target_type', 'Operator')->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe(['created', 'updated', 'updated', 'deleted'])
        ->and($entries->pluck('actor_name')->unique()->all())->toBe(['boss@orange.local'])
        ->and($entries[0]->changeSet()['after']['name'])->toBe('Acme')
        ->and($entries[0]->changeSet()['after']['secret_key'])->toBe('[hidden]')
        ->and($entries[1]->changeSet())->toBe(['name' => ['after' => 'Acme Casino', 'before' => 'Acme']])
        ->and($entries[2]->changeSet())->toBe(['secret_key' => ['after' => '[changed]', 'before' => '[hidden]']])
        ->and($entries[3]->target_label)->toBe('Acme Casino');

    // No secret ever reaches the log, in any form.
    $all = DB::table('audit_logs')->get()->toJson();
    expect(str_contains($all, 'super-secret-value'))->toBeFalse()
        ->and(str_contains($all, 'another-secret'))->toBeFalse();
});

it('records nothing done without a signed-in user', function (): void {
    Operator::factory()->create()->update(['name' => 'Changed by the game flow']);

    expect(AuditLog::query()->count())->toBe(0);
});

it('chains its entries so any change or removal is found', function (): void {
    $trail = app(AuditTrail::class);
    actingAs(auditAdmin());
    foreach (['one', 'two', 'three', 'four'] as $label) {
        $trail->record('downloaded', target: ['type' => 'Report', 'id' => null, 'label' => $label]);
    }
    $ids = AuditLog::query()->orderBy('id')->pluck('id')->all();

    expect($trail->verify())->toBe(['checked' => 4, 'broken_at' => null, 'reason' => null]);
    artisan('audit:verify')->assertSuccessful();

    // The model refuses to change an entry; the database (Postgres) refuses too.
    expect(fn () => AuditLog::query()->find($ids[1])->forceFill(['target_label' => 'x'])->save())->toThrow(LogicException::class);

    // Forged behind the application's back (SQLite has no trigger): the chain shows where.
    DB::table('audit_logs')->where('id', $ids[1])->update(['target_label' => 'forged']);
    expect($trail->verify())->toMatchArray(['checked' => 1, 'broken_at' => $ids[1]]);
    artisan('audit:verify')->assertFailed();

    DB::table('audit_logs')->where('id', $ids[1])->update(['target_label' => 'two']);
    DB::table('audit_logs')->where('id', $ids[2])->delete();
    expect($trail->verify())->toMatchArray(['checked' => 2, 'broken_at' => $ids[3]]);
});

it('records sign-ins and failed sign-ins, never the password tried', function (): void {
    $user = auditAdmin();

    event(new Login('web', $user, false));
    event(new Failed('web', null, ['email' => 'intruder@example.com', 'password' => 'hunter2-guess']));

    $entries = AuditLog::query()->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe(['signed_in', 'sign_in_failed'])
        ->and($entries[0]->actor_name)->toBe('boss@orange.local')
        ->and($entries[1]->actor_type)->toBe('guest')
        ->and($entries[1]->actor_name)->toBe('intruder@example.com')
        ->and(DB::table('audit_logs')->get()->toJson())->not->toContain('hunter2-guess');
});

it('records role changes made on the user page', function (): void {
    actingAs(auditAdmin());
    $user = User::factory()->withRole('Support')->create(['email' => 'sam@orange.local']);

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['roles' => [Role::findByName('Finance')->id]])
        ->call('save')
        ->assertHasNoFormErrors();

    $entry = AuditLog::query()->where('action', 'access_changed')->sole();
    expect($entry->target_label)->toBe('sam@orange.local')
        ->and($entry->changeSet())->toBe(['roles' => ['added' => ['Finance'], 'now' => ['Finance'], 'removed' => ['Support']]]);
});

it('records report downloads with their filters', function (): void {
    actingAs(auditAdmin());

    Livewire::test(FinancialReportPage::class)->set('filters.group', 'game')->callAction('download');

    $entry = AuditLog::query()->where('action', 'downloaded')->sole();
    expect($entry->target_label)->toBe('Financial report')
        ->and($entry->changeSet()['filters']['group'])->toBe('game');
});

it('shows the audit log to admins only, with details and a chain check', function (): void {
    actingAs(auditAdmin());
    Operator::factory()->create(['name' => 'Visible Operator']);
    $entry = AuditLog::query()->where('action', 'created')->firstOrFail();

    get('/admin/audit-log')->assertOk();
    Livewire::test(ListAuditLogs::class)->loadTable()
        ->assertCanSeeTableRecords([$entry])
        ->mountTableAction('details', $entry)
        ->assertSee('Visible Operator');
    Livewire::test(ListAuditLogs::class)
        ->callAction('verify')
        ->assertNotified('The audit log is intact');

    actingAs(User::factory()->withRole('Finance')->create());
    get('/admin/audit-log')->assertForbidden();

    actingAs(User::factory()->withRole('Operator Admin')->create(['operator_id' => Operator::factory()->create()->id]));
    get('/admin/audit-log')->assertForbidden();
});
