<?php

namespace App\Services;

use App\Models\CustomSetting;
use App\Models\Deposit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

// real totals for the landing page: people signed up and money deposited
class LandingStats
{
    public static function settings(): array
    {
        return [
            'enabled' => CustomSetting::get('landing_stats.enabled', '0') === '1',
            'show_users' => CustomSetting::get('landing_stats.show_users', '1') === '1',
            'users_min' => (int) CustomSetting::get('landing_stats.users_min', 0),
            'show_deposits' => CustomSetting::get('landing_stats.show_deposits', '1') === '1',
            'deposits_min' => (float) CustomSetting::get('landing_stats.deposits_min', 0),
        ];
    }

    public static function save(array $data): void
    {
        CustomSetting::set('landing_stats.enabled', ! empty($data['enabled']) ? '1' : '0');
        CustomSetting::set('landing_stats.show_users', ! empty($data['show_users']) ? '1' : '0');
        CustomSetting::set('landing_stats.users_min', (string) (int) ($data['users_min'] ?? 0));
        CustomSetting::set('landing_stats.show_deposits', ! empty($data['show_deposits']) ? '1' : '0');
        CustomSetting::set('landing_stats.deposits_min', (string) (float) ($data['deposits_min'] ?? 0));
    }

    // every account except admins
    public static function users(): int
    {
        return User::whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))->count();
    }

    // same deposits that count for team volume: paid, and not excluded by an admin
    public static function depositVolume(): float
    {
        return (float) Deposit::real()->countsForVolume()->sum('actually_paid');
    }

    // what visitors see: only the stats switched on and past their minimum
    public static function visible(): array
    {
        $settings = static::settings();

        if (! $settings['enabled']) {
            return [];
        }

        // many visitors refresh at once, so count at most every 30 seconds
        $totals = Cache::remember('landing_stats.totals', 30, fn () => [
            'users' => static::users(),
            'deposits' => static::depositVolume(),
        ]);

        $stats = [];

        if ($settings['show_users'] && $totals['users'] >= $settings['users_min']) {
            $stats['users'] = $totals['users'];
        }

        if ($settings['show_deposits'] && $totals['deposits'] >= $settings['deposits_min']) {
            $stats['deposits'] = $totals['deposits'];
        }

        return $stats;
    }
}
