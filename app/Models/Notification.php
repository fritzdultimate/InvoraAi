<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model {
    protected $guarded = [];

    protected $casts = [
        'meta' => 'array',
        'is_critical' => 'boolean',
        'created_at' => 'datetime'
    ];

    // The user's own notifications, plus global ones created after they joined
    // (so a new account doesn't inherit the whole history of global notifications).
    public function scopeVisibleTo($query, $user) {
        return $query->where(function ($q) use ($user) {
            $q->where('notifications.user_id', $user->id)
              ->orWhere(function ($g) use ($user) {
                  $g->whereNull('notifications.user_id')
                    ->where('notifications.created_at', '>=', $user->created_at);
              });
        });
    }

    public function scopeCritical($query) {
        return $query->where('is_critical', true);
    }

    public function users() {
        return $this->belongsToMany(User::class)
            ->withPivot('read_at', 'dismissed_at')
            ->withTimestamps();
    }
}
