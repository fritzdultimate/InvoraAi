<?php

namespace App\Filament\Resources\CardOrders;

use App\Enums\CardOrderStatus;
use App\Models\CardOrder;
use App\Services\Card\CardOrderException;
use App\Services\Card\CardOrderService;
use App\Services\Card\CardWalletService;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/**
 * The order workflow buttons, shared by the table and the view page.
 * Each button only shows when it is the next valid step for that order.
 */
class CardOrderActions
{
    public static function all(): array
    {
        return [
            self::step(CardOrderStatus::APPROVED, 'Approve', 'heroicon-o-check-badge', 'success'),
            self::step(CardOrderStatus::PROCESSING, 'Start production', 'heroicon-o-cog-6-tooth', 'info'),

            Action::make('ship')
                ->label('Mark shipped')
                ->icon('heroicon-o-truck')
                ->color('primary')
                ->visible(fn (CardOrder $record) => self::next($record) === CardOrderStatus::SHIPPED)
                ->modalDescription(fn (CardOrder $record) => 'Ship to: '.$record->shippingAddress())
                ->schema([
                    TextInput::make('courier')->required()->maxLength(100)->placeholder('DHL'),
                    TextInput::make('tracking_number')->required()->maxLength(100),
                    TextInput::make('tracking_url')->label('Tracking link')->url()->maxLength(255),
                    Textarea::make('user_message')->label('Message to customer (optional)')->rows(2),
                ])
                ->action(fn (array $data, CardOrder $record) => self::run(
                    fn () => app(CardOrderService::class)->advance($record, CardOrderStatus::SHIPPED, $data),
                    'Order marked as shipped'
                )),

            Action::make('activate')
                ->label('Activate card')
                ->icon('heroicon-o-bolt')
                ->color('success')
                ->visible(fn (CardOrder $record) => self::next($record) === CardOrderStatus::ACTIVE)
                ->requiresConfirmation()
                ->modalDescription('The customer can top up and use the card balance once it is active.')
                ->schema([
                    Textarea::make('user_message')->label('Message to customer (optional)')->rows(2),
                ])
                ->action(fn (array $data, CardOrder $record) => self::run(
                    fn () => app(CardOrderService::class)->advance($record, CardOrderStatus::ACTIVE, $data),
                    'Card activated'
                )),

            Action::make('reject')
                ->label('Reject & refund')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (CardOrder $record) => $record->status->isOpen())
                ->requiresConfirmation()
                ->modalDescription(fn (CardOrder $record) => '$'.number_format($record->fee, 2).' goes back to the customer\'s balance. This cannot be undone.')
                ->schema([
                    Textarea::make('reason')->label('Reason shown to the customer')->required()->rows(3)->maxLength(500),
                ])
                ->action(fn (array $data, CardOrder $record) => self::run(
                    fn () => app(CardOrderService::class)->reject($record, $data['reason']),
                    'Order rejected and fee refunded'
                )),

            Action::make('adjust')
                ->label('Adjust balance')
                ->icon('heroicon-o-banknotes')
                ->color('gray')
                ->visible(fn (CardOrder $record) => $record->status === CardOrderStatus::ACTIVE)
                ->modalDescription(fn (CardOrder $record) => 'Current card balance: $'.number_format($record->balance, 2).'. This changes the card only, not the wallet.')
                ->schema([
                    Radio::make('type')->options(['credit' => 'Credit (add)', 'debit' => 'Debit (take)'])->default('credit')->inline()->required(),
                    TextInput::make('amount')->numeric()->minValue(0.01)->prefix('$')->required(),
                    TextInput::make('description')->label('Shown in the card history')->required()->maxLength(150),
                ])
                ->action(fn (array $data, CardOrder $record) => self::run(
                    fn () => app(CardWalletService::class)->adjust($record, $data['type'], (float) $data['amount'], $data['description'], auth()->user()),
                    'Card balance updated'
                )),

            Action::make('freeze')
                ->label('Freeze card')
                ->icon('heroicon-o-lock-closed')
                ->color('warning')
                ->visible(fn (CardOrder $record) => $record->status === CardOrderStatus::ACTIVE && ! $record->isFrozen())
                ->requiresConfirmation()
                ->modalDescription('The customer can\'t top up or move money off the card while it is frozen.')
                ->schema([
                    TextInput::make('reason')->label('Reason shown to the customer (optional)')->maxLength(200),
                ])
                ->action(fn (array $data, CardOrder $record) => self::run(
                    fn () => app(CardWalletService::class)->freeze($record, $data['reason'] ?? null),
                    'Card frozen'
                )),

            Action::make('unfreeze')
                ->label('Unfreeze card')
                ->icon('heroicon-o-lock-open')
                ->color('success')
                ->visible(fn (CardOrder $record) => $record->isFrozen())
                ->requiresConfirmation()
                ->action(fn (CardOrder $record) => self::run(
                    fn () => app(CardWalletService::class)->unfreeze($record),
                    'Card unfrozen'
                )),

            Action::make('note')
                ->label('Internal note')
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->fillForm(fn (CardOrder $record) => ['admin_note' => $record->admin_note])
                ->schema([
                    Textarea::make('admin_note')->label('Only admins see this')->rows(4),
                ])
                ->action(fn (array $data, CardOrder $record) => $record->update(['admin_note' => $data['admin_note']])),
        ];
    }

    protected static function step(CardOrderStatus $to, string $label, string $icon, string $color): Action
    {
        return Action::make('to_'.$to->value)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->visible(fn (CardOrder $record) => self::next($record) === $to)
            ->requiresConfirmation()
            ->schema([
                Textarea::make('user_message')->label('Message to customer (optional)')->rows(2),
            ])
            ->action(fn (array $data, CardOrder $record) => self::run(
                fn () => app(CardOrderService::class)->advance($record, $to, $data),
                "Order moved to {$to->label()}"
            ));
    }

    protected static function next(CardOrder $record): ?CardOrderStatus
    {
        return app(CardOrderService::class)->nextStatus($record);
    }

    protected static function run(callable $work, string $done): void
    {
        try {
            $work();
            Notification::make()->title($done)->success()->send();
        } catch (CardOrderException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
