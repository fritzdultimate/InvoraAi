<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardTransaction extends Model
{
    public const TYPES = [
        'topup' => 'Top-up',
        'withdrawal' => 'Moved to wallet',
        'credit' => 'Credit',
        'debit' => 'Debit',
    ];

    protected $fillable = [
        'card_order_id', 'user_id', 'type', 'amount', 'fee', 'balance_after', 'description', 'wallet', 'ledger_id', 'admin_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'balance_after' => 'decimal:2',
    ];

    public function card(): BelongsTo
    {
        return $this->belongsTo(CardOrder::class, 'card_order_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isIncoming(): bool
    {
        return in_array($this->type, ['topup', 'credit']);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
