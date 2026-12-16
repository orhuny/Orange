<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Csv;
use App\Domain\Reporting\FinancialReport;
use App\Filament\Reports\ReportPage;
use App\Filament\Resources\PlayerResource;
use App\Support\AccessControl;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance's report: stake, wins, GGR and RTP of settled bets by day, month, operator, game
 * or player, each currency on its own rows, with the period's totals and a CSV download.
 * Grouped by operator it is the operator statement; by game, the RTP report (actual
 * against target); by player, the biggest winners and losers.
 */
class FinancialReportPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?string $navigationLabel = 'Financial report';

    protected static ?string $title = 'Financial report';

    protected static ?string $slug = 'reports/financial';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.reports.financial';

    /** The column the table is sorted by, and for which grouping (a new grouping starts on its default). */
    public ?string $sort = null;

    public ?string $direction = null;

    public ?string $sortGroup = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('reports.view');
    }

    public function getSubheading(): string
    {
        return 'Settled bets, counted on the day they settled (UTC). GGR is stake less wins; RTP is wins as a share of stake.';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(['md' => 3, 'xl' => 6])->schema([
                Select::make('group')
                    ->label('Group by')
                    ->options(FinancialReport::GROUPS)
                    ->default('day')
                    ->selectablePlaceholder(false),
                self::fromField(),
                self::untilField(),
                self::currencyField(),
                self::operatorField(),
                self::gameField(),
            ]),
        ]);
    }

    /** @return array<string, string> */
    protected function filterDefaults(): array
    {
        return [...parent::filterDefaults(), 'group' => 'day'];
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, FinancialReport::SORTS, true)) {
            return;
        }
        $report = $this->report();
        $this->direction = $report->sort === $column ? ($report->direction === 'asc' ? 'desc' : 'asc') : ($column === 'key' ? 'asc' : 'desc');
        $this->sort = $column;
        $this->sortGroup = $report->group;
    }

    protected function report(): FinancialReport
    {
        $group = $this->filters['group'] ?? 'day';
        $group = is_string($group) ? $group : 'day';
        $sorted = $this->sortGroup === $group;

        return new FinancialReport(
            $this->period(),
            $group,
            $this->currency(),
            $this->operatorId(),
            $this->gameId(),
            $sorted ? $this->sort : null,
            $sorted ? $this->direction : null,
        );
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $report = $this->report();
        $limit = $report->group === 'player' ? FinancialReport::PLAYER_LIMIT : null;
        $rows = $report->rows($limit);

        return [
            'report' => $report,
            'rows' => $rows,
            'totals' => $report->totals(),
            // Only worth counting when the screen may not show every row.
            'count' => $limit !== null && count($rows) >= $limit ? $report->count() : count($rows),
            'playerUrl' => fn (string $id): ?string => auth()->user()?->can('players.view') ? PlayerResource::getUrl('view', ['record' => $id]) : null,
            'showOperator' => AccessControl::operatorId() === null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->download()),
        ];
    }

    protected function download(): StreamedResponse
    {
        $report = $this->report();

        return $this->audited(Csv::download($report->csv(), "financial-report_by-{$report->group}_{$report->period->slug()}.csv"));
    }
}
