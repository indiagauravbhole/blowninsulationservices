<?php

namespace App\Filament\Pages;

use App\Models\Contract;
use App\Services\MusterSheetService;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;

class MusterSheet extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon  = 'heroicon-o-table-cells';
    protected static ?string $navigationLabel = 'Muster Sheet';
    protected static ?string $navigationGroup = 'Attendance';
    protected static ?int    $navigationSort  = 2;
    protected static string  $view            = 'filament.pages.muster-sheet';

    // ── Permissions ────────────────────────────────────────────────────────
    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_any_attendance') ?? false;
    }

    // ── Livewire state ────────────────────────────────────────────────────────

    public ?array $filterData = [];

    /** Rows keyed 0-N, each containing employee info + ['days'][1..31] data. */
    public array $musterData = [];

    /**
     * For each calendar day 1-31:
     *   present  → sum of day weights (P=1, P/2=0.5, A=0) that day
     *   marked   → number of employees with ANY record that day
     */
    public array $dailySummary = [];

    public bool    $searched          = false;
    public ?int    $selectedContract  = null;
    public ?int    $selectedMonth     = null;
    public ?int    $selectedYear      = null;
    public ?int    $daysInMonth       = null;
    public ?string $monthYearLabel    = null;
    public ?string $contractLabel     = null;
    public ?string $transactionId     = null;
    public ?string $establishmentName = null;

    // ── Boot ──────────────────────────────────────────────────────────────────

    public function mount(): void
    {
        $this->filterForm->fill([
            'month' => (int) now()->format('n'),
            'year'  => (int) now()->format('Y'),
        ]);
    }

    // ── Filter form ───────────────────────────────────────────────────────────

    public function filterForm(Form $form): Form
    {
        $months = collect(range(1, 12))
            ->mapWithKeys(fn ($m) => [$m => Carbon::create()->month($m)->format('F')])
            ->toArray();

        $years = collect(range((int) now()->format('Y'), 2024, -1))
            ->mapWithKeys(fn ($y) => [$y => (string) $y])
            ->toArray();

        return $form
            ->schema([
                Forms\Components\Select::make('contract_id')
                    ->label('Job / Contract (Transaction ID)')
                    ->options(
                        Contract::with(['vendor', 'client'])
                            ->orderBy('work_order_code')
                            ->get()
                            ->mapWithKeys(fn ($c) => [
                                $c->id => trim(
                                    ($c->transaction_no ? "[{$c->transaction_no}] " : '') .
                                    "{$c->work_order_code} – {$c->contract_title} (" .
                                    ($c->client?->name ?? $c->vendor?->name ?? '—') . ')'
                                ),
                            ])
                    )
                    ->searchable()
                    ->required()
                    ->placeholder('Select a contract…')
                    ->columnSpan(2),

                Forms\Components\Select::make('month')
                    ->label('Month')
                    ->options($months)
                    ->required()
                    ->default((int) now()->format('n')),

                Forms\Components\Select::make('year')
                    ->label('Year')
                    ->options($years)
                    ->required()
                    ->default((int) now()->format('Y')),
            ])
            ->columns(4)
            ->statePath('filterData');
    }

    protected function getForms(): array
    {
        return ['filterForm'];
    }

    // ── Search action ─────────────────────────────────────────────────────────

    public function search(): void
    {
        $data = $this->filterForm->getState();

        $this->selectedContract = (int) $data['contract_id'];
        $this->selectedMonth    = (int) $data['month'];
        $this->selectedYear     = (int) $data['year'];

        $payload = app(MusterSheetService::class)->build(
            $this->selectedContract,
            $this->selectedMonth,
            $this->selectedYear,
        );

        $this->daysInMonth       = $payload['daysInMonth'];
        $this->monthYearLabel    = $payload['monthYearLabel'];
        $this->contractLabel     = $payload['contractLabel'];
        $this->transactionId     = $payload['transactionId'];
        $this->establishmentName = $payload['establishmentName'];
        $this->musterData        = $payload['musterData'];
        $this->dailySummary      = $payload['dailySummary'];
        $this->searched          = true;
    }

    // ── View helpers ──────────────────────────────────────────────────────────

    public function getPrintUrl(): string
    {
        if (! $this->searched) {
            return '#';
        }

        return route('muster-sheet.print', [
            'contract_id' => $this->selectedContract,
            'month'       => $this->selectedMonth,
            'year'        => $this->selectedYear,
        ]);
    }

    public function getExportUrl(): string
    {
        if (! $this->searched) {
            return '#';
        }

        return route('muster-sheet.export', [
            'contract_id' => $this->selectedContract,
            'month'       => $this->selectedMonth,
            'year'        => $this->selectedYear,
        ]);
    }

    public function getAggregatePresentDays(): float
    {
        return round((float) collect($this->musterData)->sum('total_present'), 2);
    }

    public function getAggregateOtHours(): float
    {
        return round((float) collect($this->musterData)->sum('total_ot'), 2);
    }

    public function formatDayCount(float $value): string
    {
        return MusterSheetService::formatDayCount($value);
    }

    public function isCurrentMonth(): bool
    {
        return $this->selectedMonth === (int) now()->format('n')
            && $this->selectedYear  === (int) now()->format('Y');
    }
}