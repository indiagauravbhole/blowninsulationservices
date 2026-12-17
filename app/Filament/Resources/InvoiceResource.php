<?php

namespace App\Filament\Resources;

use App\Filament\Resources\InvoiceResource\Pages;
use App\Filament\Resources\InvoiceResource\RelationManagers;
use App\Models\Admin;
use App\Models\Contract;
use App\Models\Invoice;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationGroup = 'Business Operations';
    protected static ?int $navigationSort = 4;
    protected static ?string $recordTitleAttribute = 'invoice_number';

    // ── Permissions ────────────────────────────────────────────────────────
    public static function canViewAny(): bool
    {
        return auth()->user()?->can('view_any_invoice') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create_invoice') ?? false;
    }

    public static function canEdit($r): bool
    {
        return (auth()->user()?->can('update_invoice') ?? false) && $r->isEditable();
    }

    public static function canDelete($r): bool
    {
        return (auth()->user()?->can('delete_invoice') ?? false) && $r->status === 'Submitted';
    }

    // ── Form ───────────────────────────────────────────────────────────────
    public static function form(Form $form): Form
    {
        return $form->schema([
            // ── SECTION 1: Client / Contract Auto-Search & Auto-Fetch ──────
            Forms\Components\Section::make('Contract & Client Lookup')
                ->description('Select a contract by Transaction No., Work Order Code, or Client to auto-populate Work Order and GST details.')
                ->icon('heroicon-o-magnifying-glass')
                ->schema([
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\Select::make('contract_id')
                            ->label('Contract / Client (Auto Search)')
                            ->relationship(
                                name: 'contract',
                                titleAttribute: 'contract_title',
                                modifyQueryUsing: fn (Builder $query) => $query
                                    ->with(['client', 'vendor'])
                                    ->where('overall_status', 'Active'),
                            )
                            ->searchable(['work_order_code', 'contract_title', 'transaction_no'])
                            ->preload()
                            ->live()
                            ->required()
                            ->getOptionLabelFromRecordUsing(
                                fn (Contract $r) => trim(
                                    ($r->transaction_no ? "[{$r->transaction_no}] " : '') .
                                    "[{$r->work_order_code}] {$r->contract_title}" .
                                    ($r->client ? " — {$r->client->name}" : '')
                                )
                            )
                            ->afterStateUpdated(function ($state, Set $set) {
                                $contract = $state ? Contract::with('client')->find($state) : null;
                                if ($contract) {
                                    $set('transaction_no', $contract->transaction_no ?: $contract->client?->transaction_no ?: $contract->work_order_code);
                                }
                            }),

                        Forms\Components\TextInput::make('transaction_no')
                            ->label('Transaction No.')
                            ->maxLength(50)
                            ->placeholder('Auto-fetched from contract'),
                    ]),

                    // Auto-fetched Contract / Client / Work Order details (matching Sheet 8)
                    Forms\Components\Fieldset::make('Auto-Fetched Work Order & Client Details')
                        ->columns(2)
                        ->visible(fn (Get $get) => filled($get('contract_id')))
                        ->schema([
                            Forms\Components\Placeholder::make('wo_code')
                                ->label('Work Order Code')
                                ->content(fn (Get $get) => Contract::find($get('contract_id'))?->work_order_code ?? '—'),

                            Forms\Components\Placeholder::make('vendor_code')
                                ->label('Vendor Code')
                                ->content(function (Get $get) {
                                    $c = Contract::with('client')->find($get('contract_id'));
                                    return $c?->vendor_code ?: ($c?->client?->vendor_code ?? '—');
                                }),

                            Forms\Components\Placeholder::make('wo_from')
                                ->label('Work Order From')
                                ->content(fn (Get $get) => Contract::find($get('contract_id'))?->start_date?->format('d-m-Y') ?? '—'),

                            Forms\Components\Placeholder::make('wo_to')
                                ->label('Work Order To')
                                ->content(fn (Get $get) => Contract::find($get('contract_id'))?->end_date?->format('d-m-Y') ?? '—'),

                            Forms\Components\Placeholder::make('unit_code')
                                ->label('Unit Code')
                                ->content(function (Get $get) {
                                    $c = Contract::with('client')->find($get('contract_id'));
                                    return $c?->unit_code ?: ($c?->client?->unit_code ?? '—');
                                }),

                            Forms\Components\Placeholder::make('unit_name')
                                ->label('Unit Name')
                                ->content(function (Get $get) {
                                    $c = Contract::with('client')->find($get('contract_id'));
                                    return $c?->unit_name ?: ($c?->client?->unit_name ?? '—');
                                }),

                            Forms\Components\Placeholder::make('contact_no')
                                ->label('Contact No.')
                                ->content(fn (Get $get) => Contract::with('client')->find($get('contract_id'))?->client?->mobile ?? '—'),

                            Forms\Components\Placeholder::make('email_id')
                                ->label('Email ID')
                                ->content(fn (Get $get) => Contract::with('client')->find($get('contract_id'))?->client?->email ?? '—'),

                            Forms\Components\Placeholder::make('client_gst')
                                ->label('GST Registration No.')
                                ->content(fn (Get $get) => Contract::with('client')->find($get('contract_id'))?->client?->gst_no ?? '—'),

                            Forms\Components\Placeholder::make('client_gst_state')
                                ->label('State (from GST)')
                                ->content(function (Get $get) {
                                    $client = Contract::with('client')->find($get('contract_id'))?->client;
                                    if (! $client) {
                                        return '—';
                                    }
                                    return $client->gst_state ?: ($client->gst_no ? Admin::resolveGstState($client->gst_no) : '—');
                                }),

                            Forms\Components\Placeholder::make('nature_of_work')
                                ->label('Nature of Work')
                                ->content(fn (Get $get) => Contract::find($get('contract_id'))?->nature_of_work ?? '—')
                                ->columnSpanFull(),
                        ]),
                ]),

            // ── SECTION 2: Self Create Invoice (Sheet 8) ───────────────────
            Forms\Components\Section::make('Self Create Invoice')
                ->icon('heroicon-o-document-currency-rupee')
                ->schema([
                    Forms\Components\Toggle::make('is_self_created')
                        ->label('Self Created Invoice')
                        ->default(true)
                        ->columnSpanFull(),

                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('invoice_number')
                            ->label('Invoice No.')
                            ->required()
                            ->maxLength(100),

                        Forms\Components\DatePicker::make('invoice_date')
                            ->label('Invoice Date')
                            ->required()
                            ->displayFormat('d-m-Y')
                            ->native(false),
                    ]),

                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('blown_gst_no')
                            ->label('Blown GST No.')
                            ->default(fn () => Admin::query()->whereNotNull('gst_registration_no')->value('gst_registration_no'))
                            ->maxLength(15)
                            ->placeholder('24AAAAA0000A1Z5')
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Set $set) {
                                $set('blown_gst_state', $state && strlen(trim($state)) >= 2 ? Admin::resolveGstState($state) : null);
                            }),

                        Forms\Components\TextInput::make('blown_gst_state')
                            ->label('State (from Blown GST)')
                            ->default(function () {
                                $gst = Admin::query()->whereNotNull('gst_registration_no')->value('gst_registration_no');
                                return $gst ? Admin::resolveGstState($gst) : null;
                            })
                            ->disabled()
                            ->dehydrated()
                            ->placeholder('Auto-resolved from Blown GST No.'),
                    ]),

                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\DatePicker::make('billing_period_start')
                            ->label('Bill Period Date From')
                            ->required()
                            ->displayFormat('d-m-Y')
                            ->native(false),

                        Forms\Components\DatePicker::make('billing_period_end')
                            ->label('Bill Period Date To')
                            ->required()
                            ->displayFormat('d-m-Y')
                            ->native(false)
                            ->afterOrEqual('billing_period_start'),
                    ]),

                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\Select::make('bill_category')
                            ->label('Bill Category')
                            ->options([
                                'Running Bill' => 'Running Bill',
                                'Final Bill' => 'Final Bill',
                                'Manpower' => 'Manpower',
                                'Material' => 'Material',
                                'AMC / Maintenance' => 'AMC / Maintenance',
                                'Escalation' => 'Escalation',
                                'Other' => 'Other',
                            ])
                            ->searchable()
                            ->native(false),

                        Forms\Components\Select::make('bill_type')
                            ->label('Bill Type')
                            ->options([
                                'Tax Invoice' => 'Tax Invoice',
                                'Proforma Invoice' => 'Proforma Invoice',
                                'Monthly Bill' => 'Monthly Bill',
                                'Debit Note' => 'Debit Note',
                                'Credit Note' => 'Credit Note',
                            ])
                            ->searchable()
                            ->native(false),
                    ]),

                    Forms\Components\TextInput::make('amount_billed')
                        ->label('Amount Billed (₹)')
                        ->required()
                        ->numeric()
                        ->prefix('₹')
                        ->minValue(0),

                    Forms\Components\FileUpload::make('invoice_file_path')
                        ->label('Invoice File Copy Attached (PDF)')
                        ->disk('public')
                        ->directory('invoice-docs/invoices')
                        ->acceptedFileTypes(['application/pdf', 'image/*'])
                        ->maxSize(10240)
                        ->downloadable()
                        ->openable()
                        ->columnSpanFull(),
                ]),

            // ── SECTION 3: Bill Reports (6 PDF Slots from Sheet 8) ─────────
            Forms\Components\Section::make('Bill Reports')
                ->description('Upload supporting PDF reports for this invoice (Max 10 MB each).')
                ->icon('heroicon-o-paper-clip')
                ->columns(2)
                ->collapsible()
                ->schema([
                    Forms\Components\FileUpload::make('report_measurement_abstract_path')
                        ->label('Invoice Verification Measurement Sheet Abstract Report (PDF)')
                        ->disk('public')
                        ->directory('invoice-docs/reports')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(10240)
                        ->downloadable()
                        ->openable(),

                    Forms\Components\FileUpload::make('report_material_reconciliation_path')
                        ->label('Material Cost Reconciliation Report (PDF)')
                        ->disk('public')
                        ->directory('invoice-docs/reports')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(10240)
                        ->downloadable()
                        ->openable(),

                    Forms\Components\FileUpload::make('report_checklist_establishment_path')
                        ->label('Check List Establishment Report (PDF)')
                        ->disk('public')
                        ->directory('invoice-docs/reports')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(10240)
                        ->downloadable()
                        ->openable(),

                    Forms\Components\FileUpload::make('report_site_expansion_path')
                        ->label('Site Expansion Report (PDF)')
                        ->disk('public')
                        ->directory('invoice-docs/reports')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(10240)
                        ->downloadable()
                        ->openable(),

                    Forms\Components\FileUpload::make('report_user_attachment_1_path')
                        ->label('User Attachment 1 (PDF)')
                        ->disk('public')
                        ->directory('invoice-docs/reports')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(10240)
                        ->downloadable()
                        ->openable()
                        ->columnSpanFull(),
                ]),

            // Read-only status info (visible only on edit)
            Forms\Components\Section::make('Workflow Status')
                ->schema([
                    Forms\Components\Grid::make(3)->schema([
                        Forms\Components\TextInput::make('status')
                            ->disabled(),
                        Forms\Components\DatePicker::make('submitted_on')
                            ->disabled()
                            ->native(false),
                        Forms\Components\DatePicker::make('approved_on')
                            ->disabled()
                            ->native(false),
                    ]),
                ])
                ->visibleOn('edit'),
        ]);
    }

    // ── Table ──────────────────────────────────────────────────────────────
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('transaction_no')
                    ->label('Txn No.')
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('contract.work_order_code')
                    ->label('Contract / WO')
                    ->searchable()
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('invoice_number')
                    ->label('Invoice No.')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('contract.vendor.name')
                    ->label('Vendor')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('bill_category')
                    ->label('Category')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('bill_type')
                    ->label('Type')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('invoice_date')
                    ->label('Invoice Date')
                    ->date('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('billing_period_start')
                    ->label('Billing Period')
                    ->formatStateUsing(
                        fn ($state, Invoice $record) =>
                        $record->billing_period_start->format('d M Y') .
                        ' → ' .
                        $record->billing_period_end->format('d M Y')
                    ),

                Tables\Columns\TextColumn::make('amount_billed')
                    ->label('Amount (₹)')
                    ->money('INR')
                    ->sortable(),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Submitted' => 'info',
                        'Pending_Compliance' => 'warning',
                        'Approved' => 'primary',
                        'Paid' => 'success',
                        'Rejected' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state)),

                Tables\Columns\TextColumn::make('submitted_on')
                    ->label('Submitted On')
                    ->date('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('submitted_on', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'Submitted' => 'Submitted',
                        'Pending_Compliance' => 'Pending Compliance',
                        'Approved' => 'Approved',
                        'Paid' => 'Paid',
                        'Rejected' => 'Rejected',
                    ]),

                Tables\Filters\SelectFilter::make('contract_id')
                    ->label('Contract')
                    ->relationship('contract', 'contract_title')
                    ->searchable()
                    ->preload(),

                Tables\Filters\SelectFilter::make('bill_category')
                    ->label('Bill Category')
                    ->options([
                        'Running Bill' => 'Running Bill',
                        'Final Bill' => 'Final Bill',
                        'Manpower' => 'Manpower',
                        'Material' => 'Material',
                        'AMC / Maintenance' => 'AMC / Maintenance',
                        'Escalation' => 'Escalation',
                        'Other' => 'Other',
                    ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make()
                    ->visible(fn (Invoice $r) => $r->isEditable()),
            ]);
    }

    // ── Relations ──────────────────────────────────────────────────────────
    public static function getRelations(): array
    {
        $relations = [];

        if (auth()->user()?->can('view_any_compliance_checklist')) {
            $relations[] = RelationManagers\ComplianceChecklistRelationManager::class;
        }

        if (auth()->user()?->can('view_any_compliance_document')) {
            $relations[] = RelationManagers\ComplianceDocumentsRelationManager::class;
        }

        return $relations;
    }

    // ── Pages ──────────────────────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvoices::route('/'),
            'create' => Pages\CreateInvoice::route('/create'),
            'view' => Pages\ViewInvoice::route('/{record}'),
            'edit' => Pages\EditInvoice::route('/{record}/edit'),
        ];
    }
}