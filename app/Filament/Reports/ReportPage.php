<?php

declare(strict_types=1);

namespace App\Filament\Reports;

use App\Domain\Audit\Services\AuditTrail;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Operator\Models\Operator;
use App\Domain\Operator\Models\Player;
use App\Domain\Reporting\ReportPeriod;
use App\Support\AccessControl;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What every report page shares: the period (whole UTC days), currency and operator
 * filters, kept in the URL and the session. Operator users only ever get their own
 * operator, whatever the URL says.
 */
abstract class ReportPage extends Page
{
    use HasFiltersForm;

    protected static string|\UnitEnum|null $navigationGroup = 'Reports';

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    /**
     * Filters that came from the URL or the session without some field (a link with only
     * ?filters[group]=game) get that field's default, so the form shows what the report uses.
     */
    public function booted(): void
    {
        if ($this->filters === null) {
            return;
        }
        $missing = array_filter(
            $this->filterDefaults(),
            fn (string $key): bool => ($this->filters[$key] ?? null) === null || $this->filters[$key] === '',
            ARRAY_FILTER_USE_KEY,
        );
        if ($missing !== []) {
            $this->filters = [...$this->filters, ...$missing];
            $this->getFiltersForm()->fill($this->filters);
        }
    }

    /** @return array<string, string> */
    protected function filterDefaults(): array
    {
        return ['from' => now()->subDays(6)->toDateString(), 'until' => now()->toDateString()];
    }

    /** A download is written to the audit log: which report, with which filters. */
    protected function audited(StreamedResponse $download): StreamedResponse
    {
        app(AuditTrail::class)->record('downloaded', changes: [
            'filters' => array_filter((array) $this->filters, fn (mixed $v): bool => $v !== null && $v !== ''),
            'operator' => $this->operatorId(),
        ], target: ['type' => 'Report', 'id' => null, 'label' => (string) $this->getTitle()]);

        return $download;
    }

    protected function period(): ReportPeriod
    {
        return ReportPeriod::fromInput($this->filters['from'] ?? null, $this->filters['until'] ?? null);
    }

    /** One currency, or null for every currency (each still on its own rows). */
    protected function currency(): ?string
    {
        $currency = $this->filters['currency'] ?? null;

        return is_string($currency) && preg_match('/^[A-Za-z0-9]{1,8}$/', $currency) === 1 ? $currency : null;
    }

    /** The operator the report is for: an operator user's own, else the one picked (or every one). */
    protected function operatorId(): ?string
    {
        $own = AccessControl::operatorId();
        if ($own !== null) {
            return $own;
        }
        $picked = $this->filters['operator'] ?? null;

        // operator_id is a uuid column: Postgres refuses to compare it with anything else.
        return is_string($picked) && Str::isUuid($picked) ? $picked : null;
    }

    /** The game picked, if it is one this user may see. */
    protected function gameId(): ?int
    {
        $id = $this->filters['game'] ?? null;
        if (! is_numeric($id)) {
            return null;
        }

        return AccessControl::scopeGamesToOperator(Game::query())->whereKey((int) $id)->exists() ? (int) $id : null;
    }

    protected static function fromField(): DatePicker
    {
        return DatePicker::make('from')->label('From')->native(false)->maxDate(now())
            ->default(fn (): string => now()->subDays(6)->toDateString());
    }

    protected static function untilField(): DatePicker
    {
        return DatePicker::make('until')->label('Until')->native(false)->maxDate(now())
            ->default(fn (): string => now()->toDateString());
    }

    protected static function currencyField(): Select
    {
        return Select::make('currency')
            ->label('Currency')
            ->placeholder('Every currency')
            ->options(fn (): array => self::currencies());
    }

    protected static function operatorField(): Select
    {
        return Select::make('operator')
            ->label('Operator')
            ->placeholder('All operators')
            ->searchable()
            ->options(fn (): array => Operator::query()->orderBy('name')->pluck('name', 'id')->all())
            // Operator users always get their own operator.
            ->visible(fn (): bool => AccessControl::operatorId() === null);
    }

    protected static function gameField(): Select
    {
        return Select::make('game')
            ->label('Game')
            ->placeholder('All games')
            ->options(fn (): array => AccessControl::scopeGamesToOperator(Game::query())->orderBy('name')->pluck('name', 'id')->all());
    }

    /**
     * The currencies there is anything in: the players' and the games' limits (the user's
     * operator only). Cached for ten minutes.
     *
     * @return array<string, string>
     */
    public static function currencies(): array
    {
        $operatorId = AccessControl::operatorId();

        return Cache::remember('reports.currencies:'.($operatorId ?? 'all'), 600, function () use ($operatorId): array {
            $currencies = Player::query()
                ->when($operatorId, fn ($q, string $id) => $q->where('operator_id', $id))
                ->distinct()
                ->pluck('currency')
                ->merge(GameLimit::query()->distinct()->pluck('currency'))
                ->filter(fn (mixed $c): bool => is_string($c) && $c !== '')
                ->unique()
                ->sort()
                ->values()
                ->all();

            return array_combine($currencies, $currencies);
        });
    }
}
