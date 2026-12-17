<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class LedgerTransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'ledgerTransactions';

    protected static ?string $title = 'Ledger Transactions';

    public static function canViewForRecord($ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view_any_ledger_transaction') ?? false;
    }

    protected function canCreate(): bool
    {
        return auth()->user()?->can('create_ledger_transaction') ?? false;
    }

    protected function canEdit($record): bool
    {
        return auth()->user()?->can('update_ledger_transaction') ?? false;
    }

    protected function canDelete($record): bool
    {
        return auth()->user()?->can('delete_ledger_transaction') ?? false;
    }

    protected function canDeleteAny(): bool
    {
        return auth()->user()?->can('delete_ledger_transaction') ?? false;
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\DatePicker::make('transaction_date')
                    ->label('Transaction Date')
                    ->required(),

                Forms\Components\Select::make('contract_id')
                    ->label('Contract')
                    ->relationship('contract', 'contract_title')
                    ->searchable()
                    ->preload()
                    ->default(fn () => $this->getOwnerRecord()?->current_contract_id)
                    ->nullable(),

                Forms\Components\Select::make('type')
                    ->label('Transaction Type')
                    ->options([
                        'debit' => 'Debit',
                        'credit' => 'Credit',
                    ])
                    ->helperText('Debit = Money Given / Expense | Credit = Money Received / Settlement')
                    ->required()
                    ->native(false),

                Forms\Components\TextInput::make('category')
                    ->label('Category')
                    ->placeholder('Advance, Salary, Material Purchase')
                    ->maxLength(255),

                Forms\Components\TextInput::make('expense_type')
                    ->label('Expense Type')
                    ->placeholder('Plumbing, Electrical, Civil')
                    ->maxLength(255),

                Forms\Components\TextInput::make('amount')
                    ->label('Amount')
                    ->numeric()
                    ->prefix('₹')
                    ->required(),

                Forms\Components\TextInput::make('vendor_name')
                    ->label('Vendor / Store Name')
                    ->maxLength(255),

                Forms\Components\TextInput::make('bill_number')
                    ->label('Bill Number')
                    ->maxLength(255),

                Forms\Components\FileUpload::make('bill_image')
                    ->label('Bill Image / Invoice')
                    ->directory('ledger-bills')
                    ->disk('public')
                    ->imagePreviewHeight('150')
                    ->downloadable()
                    ->openable()
                    ->acceptedFileTypes([
                        'image/jpeg',
                        'image/png',
                        'image/webp',
                        'application/pdf',
                    ]),

                Forms\Components\TextInput::make('reference_no')
                    ->label('Reference Number')
                    ->maxLength(255),

                Forms\Components\Textarea::make('description')
                    ->label('Description / Notes')
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('transaction_date')
                    ->label('Date')
                    ->date('d-m-Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('contract.contract_title')
                    ->label('Contract')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'debit' => 'danger',
                        'credit' => 'success',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('category')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('expense_type')
                    ->label('Expense Type')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('amount')
                    ->money('INR')
                    ->sortable(),

                Tables\Columns\TextColumn::make('balance')
                    ->money('INR')
                    ->sortable(),

                Tables\Columns\TextColumn::make('vendor_name')
                    ->label('Vendor')
                    ->toggleable(),

                Tables\Columns\TextColumn::make('bill_number')
                    ->label('Bill No')
                    ->toggleable(),

                Tables\Columns\ImageColumn::make('bill_image')
                    ->label('Bill')
                    ->disk('public')
                    ->square()
                    ->toggleable(),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('transaction_date', 'desc');
    }
}