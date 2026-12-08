<?php

namespace App\Filament\Resources\CardOrders\RelationManagers;

use App\Models\CardTransaction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    protected static ?string $title = 'Card history';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime()->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn ($state, CardTransaction $record) => $record->typeLabel())
                    ->color(fn (CardTransaction $record) => $record->isIncoming() ? 'success' : 'gray'),
                TextColumn::make('amount')
                    ->formatStateUsing(fn ($state, CardTransaction $record) => ($record->isIncoming() ? '+' : '-').'$'.number_format($state, 2))
                    ->color(fn (CardTransaction $record) => $record->isIncoming() ? 'success' : 'danger'),
                TextColumn::make('fee')->money('USD')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('balance_after')->label('Balance after')->money('USD'),
                TextColumn::make('description')->wrap(),
            ])
            ->filters([
                SelectFilter::make('type')->options(CardTransaction::TYPES),
            ]);
    }
}
