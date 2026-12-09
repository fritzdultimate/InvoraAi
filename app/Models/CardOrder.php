<?php

namespace App\Models;

use App\Enums\CardForm;
use App\Enums\CardNetwork;
use App\Enums\CardOrderStatus;
use App\Enums\LedgerAsset;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CardOrder extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'reference', 'user_id', 'card_product_id', 'card_name', 'network', 'form', 'design', 'fee',
        'spending_limit', 'limit_period', 'paid_from', 'status', 'name_on_card', 'phone', 'address_line1',
        'address_line2', 'city', 'state', 'postal_code', 'country', 'courier', 'tracking_number',
        'tracking_url', 'last_four', 'expiry', 'user_message', 'admin_note', 'debit_ledger_id',
        'refund_ledger_id', 'approved_at', 'processing_at', 'shipped_at', 'activated_at', 'cancelled_at',
        'rejected_at', 'refunded_at', 'card_number', 'card_number_hash', 'cvv', 'balance', 'frozen_at', 'frozen_reason',
        'paid_at', 'payment_currency',
    ];

    protected $hidden = ['card_number', 'card_number_hash', 'cvv'];

    protected $casts = [
        'network' => CardNetwork::class,
        'form' => CardForm::class,
        'status' => CardOrderStatus::class,
        'fee' => 'decimal:2',
        'spending_limit' => 'decimal:2',
        'approved_at' => 'datetime',
        'processing_at' => 'datetime',
        'shipped_at' => 'datetime',
        'activated_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'rejected_at' => 'datetime',
        'refunded_at' => 'datetime',
        'card_number' => 'encrypted',
        'cvv' => 'encrypted',
        'balance' => 'decimal:2',
        'frozen_at' => 'datetime',
        'deleted_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(CardProduct::class, 'card_product_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CardTransaction::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CardPayment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(CardPayment::class)->latestOfMany();
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    // crypto payments are refunded to the main balance
    public function refundAsset(): LedgerAsset
    {
        return LedgerAsset::tryFrom($this->paid_from) ?? LedgerAsset::MAIN;
    }

    public function paidFromLabel(): string
    {
        if ($this->paid_from === 'crypto') {
            return 'Crypto'.($this->payment_currency ? ' ('.strtoupper($this->payment_currency).')' : '');
        }

        return LedgerAsset::tryFrom($this->paid_from)?->label() ?? ucfirst((string) $this->paid_from);
    }

    public function hasNumber(): bool
    {
        return $this->card_number_hash !== null;
    }

    public function isFrozen(): bool
    {
        return $this->frozen_at !== null;
    }

    // active and not frozen: money can move in and out
    public function isUsable(): bool
    {
        return $this->status === CardOrderStatus::ACTIVE && ! $this->isFrozen();
    }

    public function maskedNumber(): string
    {
        return $this->last_four ? '•••• •••• •••• '.$this->last_four : '—';
    }

    public function formattedNumber(): string
    {
        return trim(chunk_split((string) $this->card_number, 4, ' '));
    }

    public static function newReference(): string
    {
        do {
            $reference = 'CRD-'.Str::upper(Str::random(8));
        } while (static::where('reference', $reference)->exists());

        return $reference;
    }

    public function isPhysical(): bool
    {
        return $this->form === CardForm::PHYSICAL;
    }

    // when each step of the journey happened, for the timeline
    public function stepTime(CardOrderStatus $step): ?\Illuminate\Support\Carbon
    {
        return match ($step) {
            CardOrderStatus::AWAITING_PAYMENT => $this->created_at,
            CardOrderStatus::PAYMENT_EXPIRED => null,
            CardOrderStatus::PENDING => $this->paid_at,
            CardOrderStatus::APPROVED => $this->approved_at,
            CardOrderStatus::PROCESSING => $this->processing_at,
            CardOrderStatus::SHIPPED => $this->shipped_at,
            CardOrderStatus::ACTIVE => $this->activated_at,
            CardOrderStatus::CANCELLED => $this->cancelled_at,
            CardOrderStatus::REJECTED => $this->rejected_at,
        };
    }

    public function shippingAddress(): string
    {
        return collect([$this->address_line1, $this->address_line2, $this->city, $this->state, $this->postal_code, $this->country])
            ->filter()
            ->implode(', ');
    }

    public function limitLabel(): string
    {
        return '$'.number_format($this->spending_limit).' '.(CardProduct::LIMIT_PERIODS[$this->limit_period] ?? '');
    }
}
