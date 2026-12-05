<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UsernameService
{
    public const COOLDOWN_DAYS = 7;

    // "John Doe" -> "john-doe"
    public static function normalize(string $username): string
    {
        return strtolower(preg_replace('/\s+/', '-', trim($username)));
    }

    // when the user is allowed to change again, null if they can change now
    public static function nextChangeAt(User $user): ?Carbon
    {
        if (! $user->username_changed_at) {
            return null;
        }

        $next = $user->username_changed_at->copy()->addDays(self::COOLDOWN_DAYS);

        return $next->isFuture() ? $next : null;
    }

    public static function change(User $user, string $username, string $field = 'username'): void
    {
        $username = self::normalize($username);

        if ($username === $user->name) {
            return;
        }

        if ($next = self::nextChangeAt($user)) {
            throw ValidationException::withMessages([
                $field => 'You can change your username again on ' . $next->format('M j, Y g:i A') . '.',
            ]);
        }

        Validator::make([$field => $username], [
            $field => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[a-z0-9_-]+$/',
                Rule::unique('users', 'name')->ignore($user->id),
            ],
        ], [
            "{$field}.regex" => 'Username can only contain letters, numbers, - and _.',
            "{$field}.unique" => 'This username is already taken.',
        ])->validate();

        $user->update([
            'name' => $username,
            'username_changed_at' => now(),
        ]);
    }
}
