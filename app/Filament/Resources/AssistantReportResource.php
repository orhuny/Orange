<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Assistant\Models\AssistantReport;
use App\Filament\Resources\AssistantReportResource\Pages;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * The assistant's ready-made reports: an admin writes the question once ("Last month's financial
 * report"), and anyone runs it from the Assistant page's Reports tab with one click.
 */
class AssistantReportResource extends Resource
{
    protected static ?string $model = AssistantReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Assistant reports';

    protected static ?string $modelLabel = 'assistant report';

    protected static ?string $slug = 'assistant-reports';

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 30;

    /** Everything here, listing included, is for those who write the reports. */
    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        return auth()->user()?->can('assistant_reports.manage') ? Response::allow() : Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->required()
                ->maxLength(120)
                ->helperText('What it is called in the Reports tab, and the name of each chat it starts.'),
            TextInput::make('description')
                ->maxLength(255)
                ->helperText('Shown under the name. Optional.'),
            Textarea::make('prompt')
                ->label('Question')
                ->required()
                ->rows(8)
                ->maxLength((int) config('assistant.max_question_length', 2000))
                ->helperText('Asked word for word, each time it runs. "Last month", "yesterday" or "this week" are worked out from when it runs (UTC). The answer comes in the language the question is written in.')
                ->columnSpanFull(),
            Toggle::make('for_operators')
                ->label('Operator staff see it')
                ->helperText('They get the figures of their own operator only. Turn off for reports across every operator, or about the audit log.')
                ->default(true),
            Toggle::make('is_active')
                ->label('Shown on the Assistant page')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium')->wrap()
                    ->description(fn (AssistantReport $record): ?string => $record->description),
                IconColumn::make('for_operators')->boolean()->label('Operator staff'),
                IconColumn::make('is_active')->boolean()->label('Shown'),
                TextColumn::make('updated_at')->label('Changed')->since()->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->emptyStateHeading('No reports yet')
            ->emptyStateDescription('Write a question once, and anyone can run it from the Assistant page.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAssistantReports::route('/'),
            'create' => Pages\CreateAssistantReport::route('/create'),
            'edit' => Pages\EditAssistantReport::route('/{record}/edit'),
        ];
    }
}
