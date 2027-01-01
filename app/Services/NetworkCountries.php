<?php

namespace App\Services;

use App\Models\Deposit;
use App\Models\Referral;
use App\Models\User;
use App\Support\Countries;
use Illuminate\Database\Eloquent\Builder;

// where a member's network comes from, over the same 10 levels as My Network
class NetworkCountries
{
    public const LEVELS = 10;

    public const MILESTONES = [
        1 => 'Local',
        3 => 'Regional',
        5 => 'International',
        10 => 'Continental',
        25 => 'Global',
        50 => 'Worldwide',
    ];

    // level 0 means every level
    public static function referrals(int $userId, int $level = 0): Builder
    {
        $levels = $level > 0 ? [$level] : range(1, self::LEVELS);

        return Referral::query()->where(function ($query) use ($levels, $userId) {
            foreach ($levels as $number) {
                $query->orWhere("level_{$number}_id", $userId);
            }
        });
    }

    public static function summary(int $userId, int $level = 0): array
    {
        $ids = self::referrals($userId, $level)->select('user_id');

        $rows = User::whereIn('id', $ids)
            ->groupBy('country', 'detected_country')
            ->selectRaw('country, detected_country, COUNT(*) as members, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as recent', [now()->subDays(30)])
            ->toBase()
            ->get();

        // real deposits only, the same ones My Network shows
        $volumes = Deposit::real()->countsForVolume()
            ->whereIn('user_id', $ids)
            ->join('users', 'users.id', '=', 'deposits.user_id')
            ->groupBy('users.country', 'users.detected_country')
            ->selectRaw('users.country, users.detected_country, SUM(actually_paid) as volume')
            ->toBase()
            ->get();

        $countries = [];
        $unknown = ['members' => 0, 'volume' => 0.0];
        $unmatched = [];

        foreach ($rows as $row) {
            $typed = Countries::code($row->country);
            $code = $typed ?? $row->detected_country;

            if (! $typed) {
                $unmatched[] = $row->country;
            }

            if (! $code) {
                $unknown['members'] += (int) $row->members;
                continue;
            }

            $countries[$code] ??= ['code' => $code, 'name' => Countries::name($code), 'members' => 0, 'recent' => 0, 'volume' => 0.0, 'typed' => []];
            $countries[$code]['members'] += (int) $row->members;
            $countries[$code]['recent'] += (int) $row->recent;

            if ($typed) {
                $countries[$code]['typed'][] = $row->country;
            }
        }

        foreach ($volumes as $row) {
            $code = Countries::code($row->country) ?? $row->detected_country;

            if ($code && isset($countries[$code])) {
                $countries[$code]['volume'] += (float) $row->volume;
            } else {
                $unknown['volume'] += (float) $row->volume;
            }
        }

        usort($countries, fn ($a, $b) => [$b['members'], $b['volume'], $a['name']] <=> [$a['members'], $a['volume'], $b['name']]);

        $known = array_sum(array_column($countries, 'members'));

        foreach ($countries as &$country) {
            $country['share'] = round($country['members'] / $known * 100, 1);
        }

        return ['countries' => $countries, 'unknown' => $unknown, 'unmatched' => array_unique($unmatched), 'known' => $known, 'total' => $known + $unknown['members']];
    }

    public static function milestone(int $reached): array
    {
        $current = null;

        foreach (self::MILESTONES as $needed => $name) {
            if ($reached < $needed) {
                return ['current' => $current, 'next' => $name, 'needed' => $needed, 'left' => $needed - $reached];
            }

            $current = $name;
        }

        return ['current' => $current, 'next' => null, 'needed' => null, 'left' => 0];
    }
}
