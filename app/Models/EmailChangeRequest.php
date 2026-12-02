<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailChangeRequest extends Model
{
    protected $fillable = [
        'user_id', 'new_email',
        'old_code', 'old_code_expires_at', 'old_confirmed_at',
        'new_code', 'new_code_expires_at', 'new_confirmed_at',
        'status', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'old_code_expires_at' => 'datetime',
            'old_confirmed_at' => 'datetime',
            'new_code_expires_at' => 'datetime',
            'new_confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
