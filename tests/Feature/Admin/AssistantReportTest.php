<?php

declare(strict_types=1);

use App\Domain\Assistant\Assistant;
use App\Domain\Assistant\AssistantModel;
use App\Domain\Assistant\Models\AssistantReport;
use App\Domain\Assistant\Models\Conversation;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Operator\Models\Operator;
use App\Filament\Pages\AssistantPage;
use App\Filament\Resources\AssistantReportResource;
use App\Filament\Resources\AssistantReportResource\Pages\CreateAssistantReport;
use App\Filament\Resources\AssistantReportResource\Pages\EditAssistantReport;
use App\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\FakeAssistantModel;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
    $this->claude = new FakeAssistantModel;
    app()->instance(AssistantModel::class, $this->claude);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function reportUser(string $role = 'Admin', ?Operator $operator = null): User
{
    $user = User::factory()->withRole($role)->create(['operator_id' => $operator?->id]);
    actingAs($user);

    return $user;
}

function lastMonth(): AssistantReport
{
    return AssistantReport::query()->where('name', "Last month's financial report")->sole();
}

it('comes with a few ready-made reports, last month\'s financial report first', function (): void {
    $names = AssistantReport::query()->orderBy('sort_order')->pluck('name')->all();

    expect($names)->toHaveCount(5)
        ->and($names[0])->toBe("Last month's financial report")
        ->and(lastMonth()->prompt)->toContain('whole previous calendar month');
});

it('runs a report in a new chat named after it, asking its question word for word', function (): void {
    $user = reportUser('Viewer');
    $this->claude->willReply([FakeAssistantModel::text('November: GGR 1,200.00 EUR.')]);

    Livewire::test(AssistantPage::class)
        ->call('runReport', lastMonth()->id)
        ->assertSet('working', true)
        ->call('step')
        ->assertSet('working', false)
        ->assertSee('November: GGR 1,200.00 EUR.');

    $chat = Conversation::query()->sole();
    expect($chat->title)->toBe("Last month's financial report")
        ->and($chat->user_id)->toBe($user->id)
        ->and($this->claude->requests[0]['messages'][0]['content'][1]['text'])->toBe(lastMonth()->prompt);

    $changes = json_decode((string) AuditLog::query()->where('action', 'asked_assistant')->sole()->getRawOriginal('changes'), true);
    expect($changes['report'])->toBe("Last month's financial report");
});

it('counts a report towards the daily question limit', function (): void {
    reportUser('Viewer');
    config(['assistant.daily_questions' => 1]);

    Livewire::test(AssistantPage::class)
        ->call('runReport', lastMonth()->id)
        ->call('runReport', lastMonth()->id)
        ->assertNotified();

    expect(Conversation::query()->count())->toBe(1);
});

it("keeps platform-only and hidden reports from those who shouldn't see them", function (): void {
    $operator = Operator::factory()->create();
    $platformOnly = AssistantReport::query()->where('for_operators', false)->firstOrFail();
    $hidden = AssistantReport::query()->create(['name' => 'Draft', 'prompt' => 'Not ready', 'is_active' => false]);

    $staff = reportUser('Operator Admin', $operator);
    Livewire::test(AssistantPage::class)
        ->assertSee("Last month's financial report")
        ->assertDontSee($platformOnly->name)
        ->assertDontSee('Draft')
        ->call('runReport', $platformOnly->id)
        ->call('runReport', $hidden->id);

    expect(Conversation::query()->count())->toBe(0)
        ->and(fn () => app(Assistant::class)->run($staff, $platformOnly))->toThrow(NotFoundHttpException::class);

    reportUser('Viewer');
    Livewire::test(AssistantPage::class)->assertSee($platformOnly->name)->assertDontSee('Draft');
});

it('lets those with the permission write reports, and logs it', function (): void {
    reportUser('Admin');

    Livewire::test(CreateAssistantReport::class)
        ->fillForm([
            'name' => 'Aylık bülten',
            'description' => 'Geçen ayın özeti',
            'prompt' => 'Geçen ayın finansal raporunu hazırla.',
            'for_operators' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $report = AssistantReport::query()->where('name', 'Aylık bülten')->sole();
    expect($report->sort_order)->toBe(6)
        ->and($report->for_operators)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'created')->where('target_type', 'Assistant report')->where('target_label', 'Aylık bülten')->exists())->toBeTrue();

    Livewire::test(EditAssistantReport::class, ['record' => $report->getRouteKey()])
        ->fillForm(['prompt' => str_repeat('x', 2001)])
        ->call('save')
        ->assertHasFormErrors(['prompt' => 'max']);
});

it('keeps report writing to those with the permission', function (string $role, bool $operatorUser, int $status): void {
    reportUser($role, $operatorUser ? Operator::factory()->create() : null);

    get(AssistantReportResource::getUrl())->assertStatus($status);
    $manage = Livewire::test(AssistantPage::class);
    $status === 200 ? $manage->assertSee('Manage reports') : $manage->assertDontSee('Manage reports');
})->with([
    'super admin' => ['Super Admin', false, 200],
    'admin' => ['Admin', false, 200],
    'finance' => ['Finance', false, 403],
    'viewer' => ['Viewer', false, 403],
    'operator admin' => ['Operator Admin', true, 403],
]);
