<?php

declare(strict_types=1);

namespace App\Filament\Resources\AssistantReportResource\Pages;

use App\Filament\Resources\AssistantReportResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAssistantReport extends EditRecord
{
    protected static string $resource = AssistantReportResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl();
    }
}
