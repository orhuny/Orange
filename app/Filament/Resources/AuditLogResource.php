<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Audit\Models\AuditLog;
use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Filters\DateRangeFilter;
use App\Filament\Resources\AuditLogResource\Pages;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;

/** The audit log, read-only: who changed what in the panel, and who signed in. Platform users only. */
class AuditLogResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static string $permission = 'audit';

    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?string $breadcrumb = 'Audit log';

    protected static ?string $slug = 'audit-log';

    protected static ?int $navigationSort = 90;

    /** @var array<string, string> action => label */
    public const ACTIONS = [
        'created' => 'Created',
        'updated' => 'Changed',
        'deleted' => 'Deleted',
        'restored' => 'Restored',
        'force_deleted' => 'Deleted for good',
        'access_changed' => 'Access changed',
        'exported' => 'Exported',
        'downloaded' => 'Downloaded',
        'signed_in' => 'Signed in',
        'signed_out' => 'Signed out',
        'sign_in_failed' => 'Sign-in failed',
        'asked_assistant' => 'Asked the assistant',
        'deleted_assistant_chat' => 'Deleted an assistant chat',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('When (UTC)')->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('actor_name')
                    ->label('Who')
                    ->placeholder('System')
                    ->description(fn (AuditLog $record): ?string => match ($record->getAttribute('actor_type')) {
                        'guest' => 'not signed in',
                        'system' => 'no user',
                        default => null,
                    })
                    ->searchable(),
                TextColumn::make('action')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::ACTIONS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'created', 'restored' => 'success',
                        'deleted', 'force_deleted', 'sign_in_failed' => 'danger',
                        'access_changed', 'exported', 'downloaded' => 'warning',
                        'signed_in', 'signed_out' => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('target_type')->label('What')->placeholder('—'),
                TextColumn::make('target_label')->label('Which')->placeholder('—')->searchable()->limit(40),
                TextColumn::make('ip')->label('IP')->placeholder('—')->fontFamily('mono')->toggleable(),
                TextColumn::make('id')->label('#')->fontFamily('mono')->color('gray')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')->options(self::ACTIONS),
                SelectFilter::make('target_type')
                    ->label('What')
                    ->options(fn (): array => Cache::remember('admin.audit.target-types', 300, fn (): array => AuditLog::query()
                        ->whereNotNull('target_type')->distinct()->orderBy('target_type')->pluck('target_type', 'target_type')->all())),
                SelectFilter::make('actor_id')
                    ->label('Who')
                    ->options(fn (): array => User::query()->whereNull('operator_id')->orderBy('email')->pluck('email', 'id')->all()
                        + User::query()->whereNotNull('operator_id')->orderBy('email')->pluck('email', 'id')->all())
                    ->searchable(),
                DateRangeFilter::make('created_at', 'When'),
            ])
            ->recordActions([
                Action::make('details')
                    ->label('Details')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (AuditLog $record): string => (self::ACTIONS[$record->getAttribute('action')] ?? $record->getAttribute('action'))
                        .($record->getAttribute('target_type') ? ' · '.$record->getAttribute('target_type').' '.$record->getAttribute('target_label') : ''))
                    ->modalContent(fn (AuditLog $record): View => view('filament.audit.details', ['entry' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ])
            ->defaultSort('id', 'desc')
            ->deferLoading()
            ->persistFiltersInSession();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAuditLogs::route('/'),
        ];
    }
}
