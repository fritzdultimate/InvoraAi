<?php

namespace App\Filament\Resources\CardOrders\RelationManagers;

use App\Models\CardPayment;
use App\Services\Card\CardPaymentService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Opened')->dateTime(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state, CardPayment $record) => $record->statusLabel())
                    ->color(fn (CardPayment $record) => match (true) {
                        $record->isFinished() => 'success',
                        $record->isPartial() => 'warning',
                        $record->isExpired() => 'gray',
                        default => 'info',
                    }),
                TextColumn::make('pay_amount')->label('Asked')
                    ->formatStateUsing(fn ($state, CardPayment $record) => rtrim(rtrim(number_format((float) $state, 8), '0'), '.').' '.$record->coin()),
                TextColumn::make('actually_paid')->label('Sent')
                    ->formatStateUsing(fn ($state, CardPayment $record) => rtrim(rtrim(number_format((float) $state, 8), '0'), '.') ?: '0'),
                TextColumn::make('received_usd')->label('Received')->money('USD'),
                TextColumn::make('outcome')->label('Outcome')
                    ->state(fn (CardPayment $record) => match (true) {
                        $record->credited_at !== null => 'Added to main balance',
                        $record->settled_at !== null => 'Paid the order',
                        default => '—',
                    }),
                TextColumn::make('payment_id')->label('NOWPayments ID')->fontFamily('mono')->copyable()->toggleable(),
                TextColumn::make('pay_address')->label('Address')->fontFamily('mono')->copyable()->limit(18)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('check')
                    ->label('Check now')
                    ->icon('heroicon-o-arrow-path')
                    ->hidden(fn (CardPayment $record) => $record->settled_at || $record->credited_at)
                    ->action(function (CardPayment $record) {
                        $payment = app(CardPaymentService::class)->refresh($record, true);
                        Notification::make()->title('Status: '.$payment->statusLabel())->info()->send();
                    }),
            ]);
    }
}
