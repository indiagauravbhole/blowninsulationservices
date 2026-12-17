<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\InvoiceResource;
use App\Models\Invoice;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Support\Facades\Schema;
use Throwable;

class RecentInvoicesWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected static ?string $heading = 'Recent Invoices';

    public static function canView(): bool
    {
        try {
            return Schema::hasTable((new Invoice())->getTable()) && InvoiceResource::canAccess();
        } catch (Throwable) {
            return false;
        }
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Invoice::query()
                    ->with(['contract.client'])
                    ->latest('created_at')
                    ->limit(5)
            )
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('invoice_number')
                    ->label('Invoice #')
                    ->weight('semibold')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('transaction_no')
                    ->label('Txn No.')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('contract.client.name')
                    ->label('Client')
                    ->placeholder('—')
                    ->limit(28),

                Tables\Columns\TextColumn::make('contract.work_order_code')
                    ->label('Work Order')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('invoice_date')
                    ->label('Invoice Date')
                    ->date('d M Y')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('amount_billed')
                    ->label('Amount')
                    ->formatStateUsing(fn ($state): string => '₹' . number_format((float) ($state ?? 0), 2))
                    ->alignEnd(),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'Pending_Compliance' => 'Pending Compliance',
                        null, '' => 'Unknown',
                        default => $state,
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'Submitted' => 'info',
                        'Pending_Compliance' => 'warning',
                        'Approved' => 'primary',
                        'Paid' => 'success',
                        'Rejected' => 'danger',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Logged')
                    ->since()
                    ->placeholder('—'),
            ])
            ->recordUrl(function (Invoice $record): ?string {
                try {
                    return InvoiceResource::getUrl('view', ['record' => $record]);
                } catch (Throwable) {
                    return null;
                }
            })
            ->emptyStateHeading('No invoices recorded yet')
            ->emptyStateDescription('Recent billing entries will appear here once invoices are created.');
    }
}
