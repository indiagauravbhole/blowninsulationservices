<?php

namespace App\Filament\Pages;

use App\Models\Contract;
use App\Models\HrComplianceFiling;
use App\Services\HrCompliancePayrollService;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;

class MarkHrCompliance extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon  = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationLabel = 'Mark HR Compliance';
    protected static ?string $title           = 'Mark HR Compliance & Statutory Registers';
    protected static ?string $navigationGroup = 'HR Management';
    protected static ?int    $navigationSort  = 3;
    protected static string  $view            = 'filament.pages.mark-hr-compliance';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_any_hr_compliance') ?? false;
    }

    public ?array $filterData = [];
    public ?array $filingsFormData = [];

    public bool    $searched              = false;
    public ?int    $selectedContract      = null;
    public ?int    $selectedMonth         = null;
    public ?int    $selectedYear          = null;
    public ?string $transactionId         = null;
    public ?string $establishmentName     = null;
    public ?string $principalEmployerName = null;
    public ?string $monthYearLabel        = null;
    public ?string $periodLabel           = null;

    /** @var array<int, array<string, mixed>> */
    public array $rows = [];

    /** @var array<string, float> */
    public array $totals = [];

    public function mount(): void
    {
        if (! static::canAccess()) {
            abort(403);
        }

        $this->filterForm->fill([
            'month' => (int) now()->format('n'),
            'year'  => (int) now()->format('Y'),
        ]);
    }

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
                    ->label('Select Transaction ID / Establishment')
                    ->options(
                        Contract::with(['vendor', 'client'])
                            ->orderBy('work_order_code')
                            ->get()
                            ->mapWithKeys(fn ($c) => [
                                $c->id => trim(
                                    ($c->transaction_no ? "[{$c->transaction_no}] " : '') .
                                    ($c->client?->job_no ? "({$c->client->job_no}) " : '') .
                                    ($c->client?->name ?? $c->vendor?->name ?? $c->contract_title) .
                                    " — {$c->work_order_code}"
                                ),
                            ])
                    )
                    ->searchable()
                    ->required()
                    ->placeholder('Search by Transaction ID, Job No., or Establishment…')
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

    public function filingsForm(Form $form): Form
    {
        $schemas = [];

        foreach (HrComplianceFiling::DOCUMENT_TYPES as $key => $label) {
            $schemas[] = Forms\Components\Section::make($label)
                ->columns(4)
                ->compact()
                ->schema([
                    Forms\Components\Select::make("{$key}.status")
                        ->label('Status')
                        ->options([
                            'Pending'  => 'Pending',
                            'Filed'    => 'Filed',
                            'Verified' => 'Verified',
                        ])
                        ->default('Pending')
                        ->native(false),

                    Forms\Components\TextInput::make("{$key}.challan_number")
                        ->label('Challan / TRRN / Reg. No.')
                        ->maxLength(120),

                    Forms\Components\DatePicker::make("{$key}.challan_date")
                        ->label('Filing / Payment Date')
                        ->displayFormat('d-m-Y')
                        ->native(false),

                    Forms\Components\TextInput::make("{$key}.amount")
                        ->label('Amount (₹)')
                        ->numeric()
                        ->prefix('₹')
                        ->minValue(0),

                    Forms\Components\FileUpload::make("{$key}.file_path")
                        ->label('Challan / ECR PDF Attachment')
                        ->disk('public')
                        ->directory('hr-compliance-filings')
                        ->acceptedFileTypes(['application/pdf', 'image/*'])
                        ->maxSize(10240)
                        ->downloadable()
                        ->openable()
                        ->columnSpan(2),

                    Forms\Components\TextInput::make("{$key}.remarks")
                        ->label('Remarks')
                        ->maxLength(500)
                        ->columnSpan(2),
                ]);
        }

        return $form
            ->schema($schemas)
            ->statePath('filingsFormData');
    }

    protected function getForms(): array
    {
        return ['filterForm', 'filingsForm'];
    }

    public function search(): void
    {
        $data = $this->filterForm->getState();

        $this->selectedContract = (int) $data['contract_id'];
        $this->selectedMonth    = (int) $data['month'];
        $this->selectedYear     = (int) $data['year'];

        $payload = app(HrCompliancePayrollService::class)->build(
            $this->selectedContract,
            $this->selectedMonth,
            $this->selectedYear,
        );

        $this->transactionId         = $payload['transactionId'];
        $this->establishmentName     = $payload['establishmentName'];
        $this->principalEmployerName = $payload['principalEmployerName'];
        $this->monthYearLabel        = $payload['monthYearLabel'];
        $this->periodLabel           = $payload['periodLabel'];
        $this->rows                  = $payload['rows'];
        $this->totals                = $payload['totals'];

        $fillData = [];
        foreach (array_keys(HrComplianceFiling::DOCUMENT_TYPES) as $docKey) {
            /** @var HrComplianceFiling|null $filing */
            $filing = $payload['filings']->get($docKey);
            $fillData[$docKey] = [
                'status'         => $filing?->status ?? 'Pending',
                'challan_number' => $filing?->challan_number,
                'challan_date'   => $filing?->challan_date?->format('Y-m-d'),
                'amount'         => $filing?->amount,
                'file_path'      => $filing?->file_path,
                'remarks'        => $filing?->remarks,
            ];
        }
        $this->filingsForm->fill($fillData);

        $this->searched = true;
    }

    public function saveFilings(): void
    {
        if (! $this->searched || ! $this->selectedContract || ! $this->selectedMonth || ! $this->selectedYear) {
            Notification::make()->title('Please select a contract and month first.')->warning()->send();
            return;
        }

        if (! (auth()->user()?->can('manage_hr_compliance_filings') ?? false)) {
            abort(403);
        }

        $state = $this->filingsForm->getState();
        $userName = auth()->user()?->name ?? 'system';

        foreach (array_keys(HrComplianceFiling::DOCUMENT_TYPES) as $docKey) {
            $entry = $state[$docKey] ?? [];
            HrComplianceFiling::updateOrCreate(
                [
                    'contract_id'   => $this->selectedContract,
                    'month'         => $this->selectedMonth,
                    'year'          => $this->selectedYear,
                    'document_type' => $docKey,
                ],
                [
                    'status'         => $entry['status'] ?? 'Pending',
                    'challan_number' => $entry['challan_number'] ?? null,
                    'challan_date'   => $entry['challan_date'] ?: null,
                    'amount'         => filled($entry['amount'] ?? null) ? $entry['amount'] : null,
                    'file_path'      => $entry['file_path'] ?? null,
                    'remarks'        => $entry['remarks'] ?? null,
                    'uploaded_by'    => $userName,
                ]
            );
        }

        Notification::make()
            ->success()
            ->title('Statutory Challan Filings Saved')
            ->body("Updated EPF, ESIC, Professional Tax, and GLWF records for {$this->monthYearLabel}.")
            ->send();
    }

    /** @return array<string, string> */
    public function getRegisters(): array
    {
        return HrCompliancePayrollService::REGISTERS;
    }

    public function getExportUrl(string $register = 'all'): string
    {
        if (! $this->searched) {
            return '#';
        }

        return route('hr-compliance.export', [
            'contract_id' => $this->selectedContract,
            'month'       => $this->selectedMonth,
            'year'        => $this->selectedYear,
            'register'    => $register,
        ]);
    }

    public function getPrintUrl(string $register): string
    {
        if (! $this->searched) {
            return '#';
        }

        return route('hr-compliance.print', [
            'contract_id' => $this->selectedContract,
            'month'       => $this->selectedMonth,
            'year'        => $this->selectedYear,
            'register'    => $register,
        ]);
    }
}
