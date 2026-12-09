<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One NOWPayments payment attempt for a card pre-order fee
class CardPayment extends Model
{
    // NOWPayments statuses grouped into the three steps the customer sees
    public const WAITING = ['waiting'];
    public const CONFIRMING = ['confirming', 'confirmed', 'sending'];
    public const DEAD = ['failed', 'expired', 'refunded'];

    protected $fillable = [
        'card_order_id', 'user_id', 'payment_id', 'status', 'price_amount', 'pay_currency', 'pay_amount', 'pay_address',
        'payin_extra_id', 'actually_paid', 'received_usd', 'expires_at', 'checked_at', 'settled_at', 'credited_at',
        'credit_ledger_id', 'meta',
    ];

    protected $casts = [
        'price_amount' => 'decimal:2',
        'pay_amount' => 'decimal:10',
        'actually_paid' => 'decimal:10',
        'received_usd' => 'decimal:2',
        'expires_at' => 'datetime',
        'checked_at' => 'datetime',
        'settled_at' => 'datetime',
        'credited_at' => 'datetime',
        'meta' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(CardOrder::class, 'card_order_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return $this->status === 'finished';
    }

    public function isPartial(): bool
    {
        return $this->status === 'partially_paid';
    }

    public function isDead(): bool
    {
        return in_array($this->status, self::DEAD);
    }

    public function isExpired(): bool
    {
        return $this->isDead() || ($this->status === 'waiting' && $this->expires_at && $this->expires_at->isPast());
    }

    // 1 = waiting, 2 = confirming on chain, 3 = received
    public function stage(): int
    {
        return match (true) {
            $this->isFinished() => 3,
            in_array($this->status, self::CONFIRMING) => 2,
            default => 1,
        };
    }

    // crypto still to send when the customer paid too little
    public function remainingCrypto(): float
    {
        return max(0, (float) $this->pay_amount - (float) $this->actually_paid);
    }

    public function coin(): string
    {
        return strtoupper($this->pay_currency);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isFinished() => 'Paid',
            $this->isPartial() => 'Partly paid',
            in_array($this->status, self::CONFIRMING) => 'Confirming',
            $this->isExpired() => 'Expired',
            default => 'Waiting',
        };
    }
}
