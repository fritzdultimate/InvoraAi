<?php

namespace App\Filament\Resources\CardOrders\Tables;

use App\Enums\CardNetwork;
use App\Enums\CardOrderStatus;
use App\Enums\LedgerAsset;
use App\Filament\Resources\CardOrders\CardOrderActions;
use App\Models\CardOrder;
use App\Services\Card\CardOrderService;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class CardOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('reference')
                    ->fontFamily('mono')
                    ->copyable()
                    ->searchable(),

                TextColumn::make('user.name')
                    ->label('Customer')
                    ->description(fn (CardOrder $record) => $record->user?->email)
                    ->searchable(['name', 'email']),

                TextColumn::make('card_name')
                    ->label('Card')
                    ->description(fn (CardOrder $record) => $record->network->label().' · '.$record->form->label()),

                TextColumn::make('fee')
                    ->money('USD')
                    ->sortable(),

                TextColumn::make('paid_from')
                    ->label('Paid from')
                    ->formatStateUsing(fn ($state) => LedgerAsset::from($state)->label())
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('status')
                    ->badge(),

                TextColumn::make('created_at')
                    ->label('Ordered')
                    ->since()
                    ->dateTimeTooltip()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(CardOrderStatus::class),
                SelectFilter::make('network')->options(CardNetwork::class),
                TrashedFilter::make()->label('Deleted cards'),
            ])
            ->recordClasses(fn (CardOrder $record) => $record->trashed() ? 'opacity-60' : null)
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    ...CardOrderActions::all(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    RestoreBulkAction::make()->label('Recover selected'),
                    BulkAction::make('force_delete_selected')
                        ->label('Delete selected permanently')
                        ->icon('heroicon-o-x-mark')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Only selected cards that are already in the trash are erased, with their card history. This cannot be undone.')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records) {
                            $trashed = $records->filter(fn (CardOrder $record) => $record->trashed());
                            $trashed->each(fn (CardOrder $record) => app(CardOrderService::class)->forceDelete($record));

                            Notification::make()->title($trashed->count().' card(s) permanently deleted')->success()->send();
                        }),
                ]),
            ]);
    }
}
