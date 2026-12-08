<?php

namespace App\Services\Bonus;

use App\Enums\DepositStatus;
use App\Models\CustomSetting;
use App\Models\Deposit;
use Illuminate\Support\Carbon;

// Admin settings for the matching deposit bonus (Bonuses > Matching deposit)
class MatchingBonus
{
    public const DEFAULT_TIERS = [
        ['above' => 0, 'percent' => 50],
        ['above' => 500, 'percent' => 100],
    ];

    public static function settings(): array
    {
        $tiers = json_decode(CustomSetting::get('matching.tiers', ''), true);

        return [
            'enabled' => (bool) CustomSetting::get('enabled_matching_bonus', false),
            'tiers' => is_array($tiers) && $tiers ? $tiers : self::DEFAULT_TIERS,
            'first_deposit_only' => CustomSetting::get('matching.first_deposit_only', '0') === '1',
            'min_deposit' => (float) CustomSetting::get('matching.min_deposit', 0),
            'max_bonus' => (float) CustomSetting::get('matching.max_bonus', 0),
            'include_partial' => CustomSetting::get('matching.include_partial', '1') === '1',
            'include_admin' => CustomSetting::get('matching.include_admin', '1') === '1',
            'starts_at' => CustomSetting::get('matching.starts_at', '') ?: null,
            'ends_at' => CustomSetting::get('matching.ends_at', '') ?: null,
        ];
    }

    public static function save(array $data): void
    {
        $tiers = collect($data['tiers'] ?? [])
            ->filter(fn ($t) => is_numeric($t['above'] ?? null) && is_numeric($t['percent'] ?? null))
            ->map(fn ($t) => ['above' => (float) $t['above'], 'percent' => (float) $t['percent']])
            ->sortBy('above')
            ->values()
            ->all();

        CustomSetting::set('enabled_matching_bonus', $data['enabled'] ? '1' : '0');
        CustomSetting::set('matching.tiers', json_encode($tiers));
        CustomSetting::set('matching.first_deposit_only', $data['first_deposit_only'] ? '1' : '0');
        CustomSetting::set('matching.min_deposit', (string) ($data['min_deposit'] ?: 0));
        CustomSetting::set('matching.max_bonus', (string) ($data['max_bonus'] ?: 0));
        CustomSetting::set('matching.include_partial', $data['include_partial'] ? '1' : '0');
        CustomSetting::set('matching.include_admin', $data['include_admin'] ? '1' : '0');
        CustomSetting::set('matching.starts_at', (string) ($data['starts_at'] ?? ''));
        CustomSetting::set('matching.ends_at', (string) ($data['ends_at'] ?? ''));
    }

    // highest tier the amount is above, 0 when none
    public static function percentFor(float $amount, array $tiers): float
    {
        $percent = 0;

        foreach (collect($tiers)->sortBy('above') as $tier) {
            if ($amount > (float) $tier['above']) {
                $percent = (float) $tier['percent'];
            }
        }

        return $percent;
    }

    // why this deposit gets no match, or null when it qualifies
    public static function skipReason(Deposit $deposit, array $s, bool $isPartial): ?string
    {
        $amount = (float) $deposit->actually_paid;

        if (! $s['enabled']) return 'off';
        if ($isPartial && ! $s['include_partial']) return 'partial';
        if ($deposit->isAdminCreated() && ! $s['include_admin']) return 'admin deposit';
        if ($s['min_deposit'] > 0 && $amount < $s['min_deposit']) return 'below minimum';
        if ($s['starts_at'] && now()->lt(Carbon::parse($s['starts_at']))) return 'not started';
        if ($s['ends_at'] && now()->gt(Carbon::parse($s['ends_at']))) return 'ended';

        if ($s['first_deposit_only']) {
            $hasEarlier = Deposit::real()
                ->where('user_id', $deposit->user_id)
                ->where('id', '<', $deposit->id)
                ->whereIn('status', [DepositStatus::FINISHED, DepositStatus::PARTIALLYPAID])
                ->exists();

            if ($hasEarlier) return 'not first deposit';
        }

        return null;
    }
}
