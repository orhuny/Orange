<?php

declare(strict_types=1);

namespace App\Filament\Resources\AuditLogResource\Pages;

use App\Domain\Audit\Services\AuditTrail;
use App\Filament\Resources\AuditLogResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    protected static ?string $title = 'Audit log';

    public function getSubheading(): string
    {
        return 'Who changed what in the panel, what was exported or downloaded, and who signed in. Entries are never changed or removed; each is chained to the one before it by its hash.';
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verify')
                ->label('Verify the chain')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->color('gray')
                ->action(function (): void {
                    $result = app(AuditTrail::class)->verify();
                    $result['broken_at'] === null
                        ? Notification::make()->title('The audit log is intact')->body(number_format($result['checked']).' entries checked; each follows the one before it.')->success()->send()
                        : Notification::make()->title("The chain breaks at entry #{$result['broken_at']}")->body('Because '.$result['reason'].'. '.number_format($result['checked']).' entries before it are intact.')->danger()->persistent()->send();
                }),
        ];
    }
}
