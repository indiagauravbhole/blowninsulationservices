<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ClientResource\Pages;
use App\Models\Admin;
use App\Models\Client;
use App\Models\StatecityList;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ClientResource extends Resource
{
    protected static ?string $model = Client::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-library';
    protected static ?string $navigationGroup = 'Business Operations';
    protected static ?int $navigationSort = 1;
    protected static ?string $recordTitleAttribute = 'name';

    // ── Permissions ───────────────────────────────────────────────────
    public static function canViewAny(): bool
    {
        return auth()->user()?->can('view_any_client') ?? false;
    }

    public static function canView($record): bool
    {
        return auth()->user()?->can('view_client') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create_client') ?? false;
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->can('update_client') ?? false;
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->can('delete_client') ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->can('delete_client') ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            // ── SECTION 1: General Information (Establishment) ─────────────
            Forms\Components\Section::make('General Information')
                ->description('Establishment details, auto-generated Job No., and primary/secondary contacts.')
                ->icon('heroicon-o-building-library')
                ->schema([
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('transaction_no')
                            ->label('Transaction No.')
                            ->default(fn () => Client::generateNextTransactionNo())
                            ->maxLength(50)
                            ->helperText('Auto-generated transaction reference (editable if required).'),

                        Forms\Components\TextInput::make('job_no')
                            ->label('Job No.')
                            ->default(fn () => Client::generateNextJobNo())
                            ->unique(Client::class, 'job_no', ignoreRecord: true)
                            ->maxLength(50)
                            ->helperText('Auto-generated unique Job Number.'),
                    ]),

                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Name of Establishment')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\DatePicker::make('date_of_joining')
                            ->label('Date of Joining')
                            ->displayFormat('d-m-Y')
                            ->native(false),
                    ]),

                    Forms\Components\Textarea::make('address')
                        ->label('Establishment Permanent Address')
                        ->rows(2)
                        ->columnSpanFull(),

                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('country')
                            ->label('Country')
                            ->default('India')
                            ->maxLength(100)
                            ->required(),

                        Forms\Components\Toggle::make('location_manual_entry')
                            ->label('Enter state, district, taluka & village manually')
                            ->helperText('Off: choose from list. On: type any value.')
                            ->default(false)
                            ->live(),
                    ]),

                    Forms\Components\Group::make()
                        ->hidden(fn (Get $get) => $get('location_manual_entry'))
                        ->schema([
                            Forms\Components\Grid::make(2)->schema([
                                Forms\Components\Select::make('state_dropdown')
                                    ->label('State')
                                    ->options(fn () => StatecityList::stateOptions())
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->afterStateUpdated(function (Set $set) {
                                        $set('district_dropdown', null);
                                        $set('taluka_dropdown', null);
                                        $set('village_dropdown', null);
                                    }),

                                Forms\Components\Select::make('district_dropdown')
                                    ->label('District')
                                    ->options(fn (Get $get) => StatecityList::districtOptions($get('state_dropdown')))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->disabled(fn (Get $get) => blank($get('state_dropdown')))
                                    ->afterStateUpdated(function (Set $set) {
                                        $set('taluka_dropdown', null);
                                        $set('village_dropdown', null);
                                    }),

                                Forms\Components\Select::make('taluka_dropdown')
                                    ->label('Taluka')
                                    ->options(fn (Get $get) => StatecityList::talukaOptions(
                                        $get('state_dropdown'),
                                        $get('district_dropdown'),
                                    ))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->disabled(fn (Get $get) => blank($get('district_dropdown')))
                                    ->afterStateUpdated(fn (Set $set) => $set('village_dropdown', null)),

                                Forms\Components\Select::make('village_dropdown')
                                    ->label('Village / City')
                                    ->options(fn (Get $get) => StatecityList::villageOptions(
                                        $get('state_dropdown'),
                                        $get('district_dropdown'),
                                        $get('taluka_dropdown'),
                                    ))
                                    ->searchable()
                                    ->native(false)
                                    ->disabled(fn (Get $get) => blank($get('taluka_dropdown'))),
                            ]),
                        ]),

                    Forms\Components\Group::make()
                        ->hidden(fn (Get $get) => ! $get('location_manual_entry'))
                        ->schema([
                            Forms\Components\Grid::make(2)->schema([
                                Forms\Components\TextInput::make('state_manual')
                                    ->label('State')
                                    ->maxLength(255),

                                Forms\Components\TextInput::make('district_manual')
                                    ->label('District')
                                    ->maxLength(255),

                                Forms\Components\TextInput::make('taluka_manual')
                                    ->label('Taluka')
                                    ->maxLength(255),

                                Forms\Components\TextInput::make('village_manual')
                                    ->label('Village / City')
                                    ->maxLength(255),
                            ]),
                        ]),

                    Forms\Components\TextInput::make('pincode')
                        ->label('Pin Code')
                        ->maxLength(12),

                    // Contact Persons 1 & 2
                    Forms\Components\Fieldset::make('Contact Person 1')
                        ->columns(3)
                        ->schema([
                            Forms\Components\TextInput::make('contact_person')
                                ->label('Name')
                                ->maxLength(255),

                            Forms\Components\TextInput::make('mobile')
                                ->label('Mobile')
                                ->tel()
                                ->maxLength(15),

                            Forms\Components\TextInput::make('email')
                                ->label('Email ID')
                                ->email()
                                ->maxLength(255),
                        ]),

                    Forms\Components\Fieldset::make('Contact Person 2')
                        ->columns(3)
                        ->schema([
                            Forms\Components\TextInput::make('contact_person_2')
                                ->label('Name')
                                ->maxLength(255),

                            Forms\Components\TextInput::make('mobile_2')
                                ->label('Mobile')
                                ->tel()
                                ->maxLength(15),

                            Forms\Components\TextInput::make('email_2')
                                ->label('Email ID')
                                ->email()
                                ->maxLength(255),
                        ]),
                ]),

            // ── SECTION 2: Principal Employer Details ──────────────────────
            Forms\Components\Section::make('Principal Employer Details')
                ->icon('heroicon-o-building-office-2')
                ->collapsible()
                ->schema([
                    Forms\Components\TextInput::make('principal_employer_name')
                        ->label('Name of Principal Employer')
                        ->maxLength(255)
                        ->columnSpanFull(),

                    Forms\Components\Textarea::make('principal_employer_address')
                        ->label('Principal Employer Permanent Address')
                        ->rows(2)
                        ->columnSpanFull(),

                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('principal_employer_country')
                            ->label('Country')
                            ->default('India')
                            ->maxLength(100),

                        Forms\Components\Toggle::make('principal_employer_location_manual_entry')
                            ->label('Enter Principal Employer location manually')
                            ->default(false)
                            ->live(),
                    ]),

                    Forms\Components\Group::make()
                        ->hidden(fn (Get $get) => $get('principal_employer_location_manual_entry'))
                        ->schema([
                            Forms\Components\Grid::make(2)->schema([
                                Forms\Components\Select::make('pe_state_dropdown')
                                    ->label('State')
                                    ->options(fn () => StatecityList::stateOptions())
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->afterStateUpdated(function (Set $set) {
                                        $set('pe_district_dropdown', null);
                                        $set('pe_taluka_dropdown', null);
                                        $set('pe_village_dropdown', null);
                                    }),

                                Forms\Components\Select::make('pe_district_dropdown')
                                    ->label('District')
                                    ->options(fn (Get $get) => StatecityList::districtOptions($get('pe_state_dropdown')))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->disabled(fn (Get $get) => blank($get('pe_state_dropdown')))
                                    ->afterStateUpdated(function (Set $set) {
                                        $set('pe_taluka_dropdown', null);
                                        $set('pe_village_dropdown', null);
                                    }),

                                Forms\Components\Select::make('pe_taluka_dropdown')
                                    ->label('Taluka')
                                    ->options(fn (Get $get) => StatecityList::talukaOptions(
                                        $get('pe_state_dropdown'),
                                        $get('pe_district_dropdown'),
                                    ))
                                    ->searchable()
                                    ->native(false)
                                    ->live()
                                    ->disabled(fn (Get $get) => blank($get('pe_district_dropdown')))
                                    ->afterStateUpdated(fn (Set $set) => $set('pe_village_dropdown', null)),

                                Forms\Components\Select::make('pe_village_dropdown')
                                    ->label('Village / City')
                                    ->options(fn (Get $get) => StatecityList::villageOptions(
                                        $get('pe_state_dropdown'),
                                        $get('pe_district_dropdown'),
                                        $get('pe_taluka_dropdown'),
                                    ))
                                    ->searchable()
                                    ->native(false)
                                    ->disabled(fn (Get $get) => blank($get('pe_taluka_dropdown'))),
                            ]),
                        ]),

                    Forms\Components\Group::make()
                        ->hidden(fn (Get $get) => ! $get('principal_employer_location_manual_entry'))
                        ->schema([
                            Forms\Components\Grid::make(2)->schema([
                                Forms\Components\TextInput::make('pe_state_manual')
                                    ->label('State')
                                    ->maxLength(255),

                                Forms\Components\TextInput::make('pe_district_manual')
                                    ->label('District')
                                    ->maxLength(255),

                                Forms\Components\TextInput::make('pe_taluka_manual')
                                    ->label('Taluka')
                                    ->maxLength(255),

                                Forms\Components\TextInput::make('pe_village_manual')
                                    ->label('Village / City')
                                    ->maxLength(255),
                            ]),
                        ]),

                    Forms\Components\TextInput::make('principal_employer_pincode')
                        ->label('Pin Code')
                        ->maxLength(12),
                ]),

            // ── SECTION 3: Other Information (Work Order, Unit & GST) ──────
            Forms\Components\Section::make('Other Information')
                ->icon('heroicon-o-document-text')
                ->columns(2)
                ->collapsible()
                ->schema([
                    Forms\Components\TextInput::make('work_order_code')
                        ->label('Work Order Code')
                        ->maxLength(100),

                    Forms\Components\TextInput::make('vendor_code')
                        ->label('Vendor Code')
                        ->maxLength(100),

                    Forms\Components\DatePicker::make('work_order_from')
                        ->label('Work Order From')
                        ->displayFormat('d-m-Y')
                        ->native(false),

                    Forms\Components\DatePicker::make('work_order_to')
                        ->label('Work Order To')
                        ->displayFormat('d-m-Y')
                        ->afterOrEqual('work_order_from')
                        ->native(false),

                    Forms\Components\TextInput::make('unit_code')
                        ->label('Unit Code')
                        ->maxLength(100),

                    Forms\Components\TextInput::make('unit_name')
                        ->label('Unit Name')
                        ->maxLength(255),

                    Forms\Components\TextInput::make('gst_no')
                        ->label('GST Registration No.')
                        ->maxLength(15)
                        ->placeholder('24BBBBB0000B1Z5')
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Set $set, Get $get) {
                            if ($state && strlen(trim($state)) >= 2) {
                                $resolved = Admin::resolveGstState($state);
                                $set('gst_state', $resolved ?? 'Unknown / Invalid Code');
                                if ($resolved && blank($get('gst_address_details'))) {
                                    $addr = $get('address');
                                    $set('gst_address_details', trim(($addr ? "{$addr}, " : '') . $resolved));
                                }
                            } else {
                                $set('gst_state', null);
                            }
                        }),

                    Forms\Components\TextInput::make('gst_state')
                        ->label('State (from GST)')
                        ->disabled()
                        ->dehydrated()
                        ->placeholder('Auto-fetched from GST No.'),

                    Forms\Components\Textarea::make('gst_address_details')
                        ->label('GST Address Details')
                        ->placeholder('Auto-fetched GST address details')
                        ->rows(2)
                        ->columnSpanFull(),

                    Forms\Components\Textarea::make('nature_of_work')
                        ->label('Nature of Work')
                        ->rows(2)
                        ->columnSpanFull(),
                ]),

            // ── SECTION 4: Statutory Regulatory Attachments ────────────────
            Forms\Components\Section::make('Statutory Regulatory Attachments')
                ->description('Upload all documents in PDF format (or enter text). Max 5 MB each.')
                ->icon('heroicon-o-paper-clip')
                ->columns(2)
                ->collapsible()
                ->schema([
                    // Purchase Order No. & File
                    Forms\Components\TextInput::make('purchase_order_no')
                        ->label('Purchase Order No.')
                        ->maxLength(100)
                        ->columnSpan(1),

                    Forms\Components\FileUpload::make('purchase_order_path')
                        ->label('Purchase Order (PDF)')
                        ->disk('public')
                        ->directory('client-docs/purchase-orders')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxSize(5120)
                        ->downloadable()
                        ->openable()
                        ->columnSpan(1),

                    // PAN Document
                    Forms\Components\Group::make()->schema([
                        Forms\Components\ToggleButtons::make('pan_document_mode')
                            ->label('PAN Document Input')
                            ->options(['file' => 'Upload File', 'text' => 'Enter Text'])
                            ->icons(['file' => 'heroicon-o-paper-clip', 'text' => 'heroicon-o-pencil-square'])
                            ->colors(['file' => 'primary', 'text' => 'info'])
                            ->default('file')
                            ->inline()
                            ->live(),
                        Forms\Components\FileUpload::make('pan_document_path')
                            ->label('PAN Document File')
                            ->disk('public')
                            ->directory('client-docs/pan')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->openable()
                            ->visible(fn (Get $get) => $get('pan_document_mode') === 'file'),
                        Forms\Components\Textarea::make('pan_document_text')
                            ->label('PAN Document Content')
                            ->placeholder('Type or paste PAN details here.')
                            ->rows(3)
                            ->visible(fn (Get $get) => $get('pan_document_mode') === 'text'),
                    ])->columnSpan(1),

                    // GST Certificate
                    Forms\Components\Group::make()->schema([
                        Forms\Components\ToggleButtons::make('gst_certificate_mode')
                            ->label('GST Certificate Input')
                            ->options(['file' => 'Upload File', 'text' => 'Enter Text'])
                            ->icons(['file' => 'heroicon-o-paper-clip', 'text' => 'heroicon-o-pencil-square'])
                            ->colors(['file' => 'primary', 'text' => 'info'])
                            ->default('file')
                            ->inline()
                            ->live(),
                        Forms\Components\FileUpload::make('gst_certificate_path')
                            ->label('GST Certificate File')
                            ->disk('public')
                            ->directory('client-docs/gst')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->openable()
                            ->visible(fn (Get $get) => $get('gst_certificate_mode') === 'file'),
                        Forms\Components\Textarea::make('gst_certificate_text')
                            ->label('GST Certificate Content')
                            ->placeholder('Type or paste GST details here.')
                            ->rows(3)
                            ->visible(fn (Get $get) => $get('gst_certificate_mode') === 'text'),
                    ])->columnSpan(1),

                    // User Attachment 1
                    Forms\Components\Group::make()->schema([
                        Forms\Components\ToggleButtons::make('doc_user_attachment_1_mode')
                            ->label('User Attachment 1 Input')
                            ->options(['file' => 'Upload File', 'text' => 'Enter Text'])
                            ->icons(['file' => 'heroicon-o-paper-clip', 'text' => 'heroicon-o-pencil-square'])
                            ->colors(['file' => 'primary', 'text' => 'info'])
                            ->default('file')
                            ->inline()
                            ->live(),
                        Forms\Components\FileUpload::make('doc_user_attachment_1_path')
                            ->label('User Attachment 1 File')
                            ->disk('public')
                            ->directory('client-docs/attachments')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->openable()
                            ->visible(fn (Get $get) => $get('doc_user_attachment_1_mode') === 'file'),
                        Forms\Components\Textarea::make('doc_user_attachment_1_text')
                            ->label('User Attachment 1 Content')
                            ->placeholder('Type or paste details here.')
                            ->rows(3)
                            ->visible(fn (Get $get) => $get('doc_user_attachment_1_mode') === 'text'),
                    ])->columnSpan(1),

                    // User Attachment 2
                    Forms\Components\Group::make()->schema([
                        Forms\Components\ToggleButtons::make('doc_user_attachment_2_mode')
                            ->label('User Attachment 2 Input')
                            ->options(['file' => 'Upload File', 'text' => 'Enter Text'])
                            ->icons(['file' => 'heroicon-o-paper-clip', 'text' => 'heroicon-o-pencil-square'])
                            ->colors(['file' => 'primary', 'text' => 'info'])
                            ->default('file')
                            ->inline()
                            ->live(),
                        Forms\Components\FileUpload::make('doc_user_attachment_2_path')
                            ->label('User Attachment 2 File')
                            ->disk('public')
                            ->directory('client-docs/attachments')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->openable()
                            ->visible(fn (Get $get) => $get('doc_user_attachment_2_mode') === 'file'),
                        Forms\Components\Textarea::make('doc_user_attachment_2_text')
                            ->label('User Attachment 2 Content')
                            ->placeholder('Type or paste details here.')
                            ->rows(3)
                            ->visible(fn (Get $get) => $get('doc_user_attachment_2_mode') === 'text'),
                    ])->columnSpan(1),

                    // User Attachment 3
                    Forms\Components\Group::make()->schema([
                        Forms\Components\ToggleButtons::make('doc_user_attachment_3_mode')
                            ->label('User Attachment 3 Input')
                            ->options(['file' => 'Upload File', 'text' => 'Enter Text'])
                            ->icons(['file' => 'heroicon-o-paper-clip', 'text' => 'heroicon-o-pencil-square'])
                            ->colors(['file' => 'primary', 'text' => 'info'])
                            ->default('file')
                            ->inline()
                            ->live(),
                        Forms\Components\FileUpload::make('doc_user_attachment_3_path')
                            ->label('User Attachment 3 File')
                            ->disk('public')
                            ->directory('client-docs/attachments')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->downloadable()
                            ->openable()
                            ->visible(fn (Get $get) => $get('doc_user_attachment_3_mode') === 'file'),
                        Forms\Components\Textarea::make('doc_user_attachment_3_text')
                            ->label('User Attachment 3 Content')
                            ->placeholder('Type or paste details here.')
                            ->rows(3)
                            ->visible(fn (Get $get) => $get('doc_user_attachment_3_mode') === 'text'),
                    ])->columnSpan(1),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('job_no')
                    ->label('Job No.')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('transaction_no')
                    ->label('Transaction No.')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('name')
                    ->label('Establishment')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('principal_employer_name')
                    ->label('Principal Employer')
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('work_order_code')
                    ->label('WO Code')
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('contact_person')
                    ->label('Contact Person 1')
                    ->searchable(),

                Tables\Columns\TextColumn::make('mobile')
                    ->label('Mobile'),

                Tables\Columns\TextColumn::make('gst_no')
                    ->label('GST No.')
                    ->copyable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('gst_state')
                    ->label('GST State')
                    ->badge()
                    ->color('info')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('contracts_count')
                    ->label('Contracts')
                    ->counts('contracts')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()->requiresConfirmation(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClients::route('/'),
            'create' => Pages\CreateClient::route('/create'),
            'edit' => Pages\EditClient::route('/{record}/edit'),
        ];
    }

    /**
     * Map persisted location columns into form virtual fields (dropdown vs manual)
     * for both Establishment and Principal Employer addresses.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function hydrateLocationVirtualFields(array $data): array
    {
        $manual = (bool) ($data['location_manual_entry'] ?? false);
        if ($manual) {
            $data['state_manual'] = $data['state'] ?? null;
            $data['district_manual'] = $data['district'] ?? null;
            $data['taluka_manual'] = $data['taluka'] ?? null;
            $data['village_manual'] = $data['village'] ?? null;
            $data['state_dropdown'] = null;
            $data['district_dropdown'] = null;
            $data['taluka_dropdown'] = null;
            $data['village_dropdown'] = null;
        } else {
            $data['state_dropdown'] = $data['state'] ?? null;
            $data['district_dropdown'] = $data['district'] ?? null;
            $data['taluka_dropdown'] = $data['taluka'] ?? null;
            $data['village_dropdown'] = $data['village'] ?? null;
            $data['state_manual'] = null;
            $data['district_manual'] = null;
            $data['taluka_manual'] = null;
            $data['village_manual'] = null;
        }

        $peManual = (bool) ($data['principal_employer_location_manual_entry'] ?? false);
        if ($peManual) {
            $data['pe_state_manual'] = $data['principal_employer_state'] ?? null;
            $data['pe_district_manual'] = $data['principal_employer_district'] ?? null;
            $data['pe_taluka_manual'] = $data['principal_employer_taluka'] ?? null;
            $data['pe_village_manual'] = $data['principal_employer_village'] ?? null;
            $data['pe_state_dropdown'] = null;
            $data['pe_district_dropdown'] = null;
            $data['pe_taluka_dropdown'] = null;
            $data['pe_village_dropdown'] = null;
        } else {
            $data['pe_state_dropdown'] = $data['principal_employer_state'] ?? null;
            $data['pe_district_dropdown'] = $data['principal_employer_district'] ?? null;
            $data['pe_taluka_dropdown'] = $data['principal_employer_taluka'] ?? null;
            $data['pe_village_dropdown'] = $data['principal_employer_village'] ?? null;
            $data['pe_state_manual'] = null;
            $data['pe_district_manual'] = null;
            $data['pe_taluka_manual'] = null;
            $data['pe_village_manual'] = null;
        }

        return $data;
    }

    /**
     * Merge virtual location fields into persisted columns and remove virtual keys.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function collapseLocationVirtualFields(array $data): array
    {
        $manual = (bool) ($data['location_manual_entry'] ?? false);
        $data['state'] = $manual ? ($data['state_manual'] ?? null) : ($data['state_dropdown'] ?? null);
        $data['district'] = $manual ? ($data['district_manual'] ?? null) : ($data['district_dropdown'] ?? null);
        $data['taluka'] = $manual ? ($data['taluka_manual'] ?? null) : ($data['taluka_dropdown'] ?? null);
        $data['village'] = $manual ? ($data['village_manual'] ?? null) : ($data['village_dropdown'] ?? null);

        $peManual = (bool) ($data['principal_employer_location_manual_entry'] ?? false);
        $data['principal_employer_state'] = $peManual ? ($data['pe_state_manual'] ?? null) : ($data['pe_state_dropdown'] ?? null);
        $data['principal_employer_district'] = $peManual ? ($data['pe_district_manual'] ?? null) : ($data['pe_district_dropdown'] ?? null);
        $data['principal_employer_taluka'] = $peManual ? ($data['pe_taluka_manual'] ?? null) : ($data['pe_taluka_dropdown'] ?? null);
        $data['principal_employer_village'] = $peManual ? ($data['pe_village_manual'] ?? null) : ($data['pe_village_dropdown'] ?? null);

        unset(
            $data['state_dropdown'],
            $data['state_manual'],
            $data['district_dropdown'],
            $data['district_manual'],
            $data['taluka_dropdown'],
            $data['taluka_manual'],
            $data['village_dropdown'],
            $data['village_manual'],
            $data['pe_state_dropdown'],
            $data['pe_state_manual'],
            $data['pe_district_dropdown'],
            $data['pe_district_manual'],
            $data['pe_taluka_dropdown'],
            $data['pe_taluka_manual'],
            $data['pe_village_dropdown'],
            $data['pe_village_manual'],
        );

        return $data;
    }
}