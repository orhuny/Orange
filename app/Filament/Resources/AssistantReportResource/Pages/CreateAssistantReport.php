<?php

declare(strict_types=1);

namespace App\Filament\Resources\AssistantReportResource\Pages;

use App\Domain\Assistant\Models\AssistantReport;
use App\Filament\Resources\AssistantReportResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAssistantReport extends CreateRecord
{
    protected static string $resource = AssistantReportResource::class;

    /** A new report goes to the end of the list. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['sort_order'] = (int) AssistantReport::query()->max('sort_order') + 1;

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl();
    }
}
