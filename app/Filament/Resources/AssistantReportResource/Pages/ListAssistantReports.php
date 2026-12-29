<?php

declare(strict_types=1);

namespace App\Filament\Resources\AssistantReportResource\Pages;

use App\Filament\Resources\AssistantReportResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAssistantReports extends ListRecords
{
    protected static string $resource = AssistantReportResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
