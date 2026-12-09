<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CardOrderStatus: string implements HasLabel, HasColor
{
    case AWAITING_PAYMENT = 'awaiting_payment';
    case PAYMENT_EXPIRED = 'payment_expired';
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case PROCESSING = 'processing';
    case SHIPPED = 'shipped';
    case ACTIVE = 'active';
    case CANCELLED = 'cancelled';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::AWAITING_PAYMENT => 'Awaiting payment',
            self::PAYMENT_EXPIRED => 'Payment expired',
            self::PENDING => 'Under review',
            self::APPROVED => 'Approved',
            self::PROCESSING => 'In production',
            self::SHIPPED => 'Shipped',
            self::ACTIVE => 'Active',
            self::CANCELLED => 'Cancelled',
            self::REJECTED => 'Rejected',
        };
    }

    // Filament colour names, also used as CSS modifiers on the dashboard
    public function color(): string
    {
        return match ($this) {
            self::AWAITING_PAYMENT => 'warning',
            self::PAYMENT_EXPIRED => 'gray',
            self::PENDING => 'warning',
            self::APPROVED, self::PROCESSING => 'info',
            self::SHIPPED => 'primary',
            self::ACTIVE => 'success',
            self::CANCELLED => 'gray',
            self::REJECTED => 'danger',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::CANCELLED, self::REJECTED]);
    }

    // placed but the fee hasn't been paid yet
    public function isUnpaid(): bool
    {
        return in_array($this, [self::AWAITING_PAYMENT, self::PAYMENT_EXPIRED]);
    }

    // statuses that don't hold stock or count toward the per-user limit
    public static function released(): array
    {
        return [self::CANCELLED->value, self::REJECTED->value, self::PAYMENT_EXPIRED->value];
    }

    public function isOpen(): bool
    {
        return ! $this->isClosed() && $this !== self::ACTIVE;
    }

    // the steps an order goes through, in order
    public static function journey(CardForm $form): array
    {
        return $form === CardForm::PHYSICAL
            ? [self::AWAITING_PAYMENT, self::PENDING, self::APPROVED, self::PROCESSING, self::SHIPPED, self::ACTIVE]
            : [self::AWAITING_PAYMENT, self::PENDING, self::APPROVED, self::PROCESSING, self::ACTIVE];
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])->all();
    }
}
