<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContractResource\Pages;
use App\Filament\Resources\ContractResource\RelationManagers;
use App\Models\Contract;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContractResource extends Resource
{
    protected static ?string $model = Contract::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $navigationGroup = 'Business Operations';
    protected static ?int $navigationSort = 3;
    protected static ?string $recordTitleAttribute = 'contract_title';

    // ── Permissions ────────────────────────────────────────────────────────
    public static function canViewAny(): bool
    {
        return auth()->user()?->can('view_any_contract') ?? false;
    }

    public static function canView($record): bool
    {
        return auth()->user()?->can('view_contract') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create_contract') ?? false;
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->can('update_contract') ?? false;
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->can('delete_contract') ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->can('delete_contract') ?? false;
    }

    // ── Form ───────────────────────────────────────────────────────────────
    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Tabs::make('Contract')
                ->tabs([

                    // ── Tab 1: Contract Details ────────────────────────────
                    Forms\Components\Tabs\Tab::make('Contract Details')
                        ->icon('heroicon-o-clipboard-document-list')
                        ->schema([
                            Forms\Components\Grid::make(3)->schema([
                                Forms\Components\TextInput::make('transaction_no')
                                    ->label('Transaction No.')
                                    ->maxLength(50)
                                    ->placeholder('Auto-filled from Client'),

                                Forms\Components\TextInput::make('work_order_code')
                                    ->label('Work Order / PO Number')
                                    ->required()
                                    ->unique(ignoreRecord: true)
                                    ->maxLength(100)
                                    ->placeholder('e.g. WO-2024-1052'),

                                Forms\Components\TextInput::make('vendor_code')
                                    ->label('Vendor Code')
                                    ->maxLength(100),
                            ]),

                            Forms\Components\Grid::make(3)->schema([
                                Forms\Components\TextInput::make('contract_title')
                                    ->label('Contract Title')
                                    ->required()
                                    ->maxLength(255)
                                    ->placeholder('e.g. Annual Insulation Maintenance — HQ'),

                                Forms\Components\TextInput::make('unit_code')
                                    ->label('Unit Code')
                                    ->maxLength(100),

                                Forms\Components\TextInput::make('unit_name')
                                    ->label('Unit Name')
                                    ->maxLength(255),
                            ]),

                            Forms\Components\Textarea::make('nature_of_work')
                                ->label('Nature of Work / Scope')
                                ->rows(3)
                                ->maxLength(2000),

                            Forms\Components\Grid::make(3)->schema([
                                Forms\Components\DatePicker::make('start_date')
                                    ->required()
                                    ->label('Start Date')
                                    ->native(false),

                                Forms\Components\DatePicker::make('end_date')
                                    ->required()
                                    ->label('End Date')
                                    ->native(false)
                                    ->afterOrEqual('start_date'),

                                Forms\Components\Select::make('overall_status')
                                    ->label('Status')
                                    ->options([
                                        'Active' => 'Active',
                                        'Expired' => 'Expired',
                                        'Terminated' => 'Terminated',
                                    ])
                                    ->default('Active')
                                    ->required(),
                            ]),
                        ]),

                    // ── Tab 2: Vendor Details ──────────────────────────────
                    Forms\Components\Tabs\Tab::make('Vendor Details')
                        ->icon('heroicon-o-building-office')
                        ->schema([
                            Forms\Components\Select::make('vendor_id')
                                ->label('Vendor / Contractor')
                                ->relationship('vendor', 'name')
                                ->searchable()
                                ->preload()
                                ->required()
                                ->columnSpanFull(),
                        ]),

                    // ── Tab 3: Client Details (Auto-Search & Auto-Fetch) ───
                    Forms\Components\Tabs\Tab::make('Client Details')
                        ->icon('heroicon-o-building-library')
                        ->schema([
                            Forms\Components\Select::make('client_id')
                                ->label('Select Client (Search by Name, Transaction No., or Job No.)')
                                ->relationship('client', 'name')
                                ->getOptionLabelFromRecordUsing(fn (\App\Models\Client $c) => trim(
                                    ($c->transaction_no ? "[{$c->transaction_no}] " : '') .
                                    ($c->job_no ? "({$c->job_no}) " : '') .
                                    $c->name
                                ))
                                ->searchable(['name', 'transaction_no', 'job_no', 'work_order_code'])
                                ->preload()
                                ->live()
                                ->required()
                                ->afterStateUpdated(function ($state, Forms\Set $set, Forms\Get $get) {
                                    $client = $state ? \App\Models\Client::find($state) : null;
                                    if (! $client) {
                                        return;
                                    }

                                    if (blank($get('transaction_no')) && filled($client->transaction_no)) {
                                        $set('transaction_no', $client->transaction_no);
                                    }
                                    if (blank($get('work_order_code')) && filled($client->work_order_code)) {
                                        $set('work_order_code', $client->work_order_code);
                                    }
                                    if (blank($get('vendor_code')) && filled($client->vendor_code)) {
                                        $set('vendor_code', $client->vendor_code);
                                    }
                                    if (blank($get('unit_code')) && filled($client->unit_code)) {
                                        $set('unit_code', $client->unit_code);
                                    }
                                    if (blank($get('unit_name')) && filled($client->unit_name)) {
                                        $set('unit_name', $client->unit_name);
                                    }
                                    if (blank($get('nature_of_work')) && filled($client->nature_of_work)) {
                                        $set('nature_of_work', $client->nature_of_work);
                                    }
                                    if (blank($get('start_date')) && $client->work_order_from) {
                                        $set('start_date', $client->work_order_from->format('Y-m-d'));
                                    }
                                    if (blank($get('end_date')) && $client->work_order_to) {
                                        $set('end_date', $client->work_order_to->format('Y-m-d'));
                                    }
                                })
                                ->columnSpanFull(),

                            Forms\Components\Section::make('Auto-Fetched Client Details')
                                ->columns(2)
                                ->visible(fn (Forms\Get $get) => filled($get('client_id')))
                                ->schema([
                                    Forms\Components\Placeholder::make('client_job_no')
                                        ->label('Job No. / Transaction No.')
                                        ->content(function (Forms\Get $get) {
                                            $c = \App\Models\Client::find($get('client_id'));
                                            return $c ? trim(($c->job_no ?? '—') . ' / ' . ($c->transaction_no ?? '—')) : '—';
                                        }),
                                    Forms\Components\Placeholder::make('client_pe')
                                        ->label('Principal Employer')
                                        ->content(fn (Forms\Get $get) => \App\Models\Client::find($get('client_id'))?->principal_employer_name ?? '—'),
                                    Forms\Components\Placeholder::make('client_gst')
                                        ->label('GST Registration No. & State')
                                        ->content(function (Forms\Get $get) {
                                            $c = \App\Models\Client::find($get('client_id'));
                                            return $c ? trim(($c->gst_no ?? '—') . ($c->gst_state ? " ({$c->gst_state})" : '')) : '—';
                                        }),
                                    Forms\Components\Placeholder::make('client_contact')
                                        ->label('Primary Contact')
                                        ->content(function (Forms\Get $get) {
                                            $c = \App\Models\Client::find($get('client_id'));
                                            return $c ? trim(($c->contact_person ?? '—') . ($c->mobile ? " · {$c->mobile}" : '')) : '—';
                                        }),
                                    Forms\Components\Placeholder::make('client_address')
                                        ->label('Establishment Address')
                                        ->content(fn (Forms\Get $get) => \App\Models\Client::find($get('client_id'))?->address ?? '—')
                                        ->columnSpanFull(),
                                ]),
                        ]),

                ])
                ->columnSpanFull(),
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
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('work_order_code')
                    ->label('WO / PO No.')
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->badge()
                    ->color('gray'),

                Tables\Columns\TextColumn::make('contract_title')
                    ->label('Contract Title')
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->limit(50),

                Tables\Columns\TextColumn::make('vendor.name')
                    ->label('Vendor')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('client.name')
                    ->label('Client')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('start_date')
                    ->label('Start')
                    ->date('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('end_date')
                    ->label('End')
                    ->date('d M Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('overall_status')
                    ->label('Status')
                    ->badge()
                    ->color(fn(string $state) => match ($state) {
                        'Active' => 'success',
                        'Expired' => 'warning',
                        'Terminated' => 'danger',
                    }),

                Tables\Columns\TextColumn::make('invoices_count')
                    ->label('Invoices')
                    ->counts('invoices')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('overall_status')
                    ->options([
                        'Active' => 'Active',
                        'Expired' => 'Expired',
                        'Terminated' => 'Terminated',
                    ]),

                Tables\Filters\Filter::make('active_period')
                    ->label('Currently Active')
                    ->query(
                        fn(Builder $q) => $q
                            ->where('overall_status', 'Active')
                            ->where('start_date', '<=', now())
                            ->where('end_date', '>=', now())
                    ),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->requiresConfirmation(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    // ── Relations ──────────────────────────────────────────────────────────
    public static function getRelations(): array
    {
        $relations = [];

        // Only show InvoicesRelationManager if user can view invoices
        if (auth()->user()?->can('view_any_invoice')) {
            $relations[] = RelationManagers\InvoicesRelationManager::class;
        }

        // Only show ContractAttachmentsRelationManager if user can view attachments
        if (auth()->user()?->can('view_any_contract_attachment')) {
            $relations[] = RelationManagers\ContractAttachmentsRelationManager::class;
        }

        return $relations;
    }

    // ── Pages ──────────────────────────────────────────────────────────────
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContracts::route('/'),
            'create' => Pages\CreateContract::route('/create'),
            'view' => Pages\ViewContract::route('/{record}'),
            'edit' => Pages\EditContract::route('/{record}/edit'),
        ];
    }

    // ── Mutate before save ─────────────────────────────────────────────────
    public static function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->user()?->name;
        return $data;
    }
}