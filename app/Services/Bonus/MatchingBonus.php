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

            // campaign shown to users
            'banner_enabled' => CustomSetting::get('matching.banner_enabled', '0') === '1',
            'show_on_deposit' => CustomSetting::get('matching.show_on_deposit', '1') === '1',
            'campaign_name' => CustomSetting::get('matching.campaign_name', ''),
            'banner_theme' => CustomSetting::get('matching.banner_theme', 'emerald'),
            'headline' => CustomSetting::get('matching.headline', ''),
            'description' => CustomSetting::get('matching.description', ''),
            'cta_label' => CustomSetting::get('matching.cta_label', ''),
            'show_countdown' => CustomSetting::get('matching.show_countdown', '1') === '1',
            'show_before_start' => CustomSetting::get('matching.show_before_start', '0') === '1',
            'dismissible' => CustomSetting::get('matching.dismissible', '1') === '1',
            'campaign_version' => CustomSetting::get('matching.campaign_version', '0'),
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

        CustomSetting::set('matching.banner_enabled', ! empty($data['banner_enabled']) ? '1' : '0');
        CustomSetting::set('matching.show_on_deposit', ! empty($data['show_on_deposit']) ? '1' : '0');
        CustomSetting::set('matching.campaign_name', trim((string) ($data['campaign_name'] ?? '')));
        CustomSetting::set('matching.banner_theme', (string) ($data['banner_theme'] ?? 'emerald'));
        CustomSetting::set('matching.headline', trim((string) ($data['headline'] ?? '')));
        CustomSetting::set('matching.description', trim((string) ($data['description'] ?? '')));
        CustomSetting::set('matching.cta_label', trim((string) ($data['cta_label'] ?? '')));
        CustomSetting::set('matching.show_countdown', ! empty($data['show_countdown']) ? '1' : '0');
        CustomSetting::set('matching.show_before_start', ! empty($data['show_before_start']) ? '1' : '0');
        CustomSetting::set('matching.dismissible', ! empty($data['dismissible']) ? '1' : '0');

        // a new version brings the banner back for users who hid the old one
        CustomSetting::set('matching.campaign_version', (string) now()->timestamp);
    }

    // 'live', 'upcoming' or null (off / ended)
    public static function status(array $s): ?string
    {
        if (! $s['enabled']) return null;
        if ($s['ends_at'] && now()->gt(Carbon::parse($s['ends_at']))) return null;
        if ($s['starts_at'] && now()->lt(Carbon::parse($s['starts_at']))) return 'upcoming';

        return 'live';
    }

    // a user who already made a paid deposit can't get a first-deposit-only match
    public static function eligible(?\App\Models\User $user, array $s): bool
    {
        if (! $user || ! $s['first_deposit_only']) return true;

        return ! Deposit::real()
            ->where('user_id', $user->id)
            ->whereIn('status', [DepositStatus::FINISHED, DepositStatus::PARTIALLYPAID])
            ->exists();
    }

    public static function maxPercent(array $s): float
    {
        return (float) collect($s['tiers'])->max('percent');
    }

    public static function pct(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2), '0'), '.') . '%';
    }

    public static function headlineText(array $s): string
    {
        return $s['headline'] ?: 'Get up to ' . self::pct(self::maxPercent($s)) . ' matched on your deposits';
    }

    public static function descriptionText(array $s): string
    {
        if ($s['description']) return $s['description'];

        $tiers = collect($s['tiers'])->sortBy('above')->map(fn ($t) => (float) $t['above'] > 0
            ? self::pct($t['percent']) . ' on deposits above $' . number_format($t['above'])
            : self::pct($t['percent']) . ' on any deposit')->implode(', ');

        $text = ($s['first_deposit_only'] ? 'Make your first deposit' : 'Deposit') . ' and we add a matching bonus to your deposit bonus balance: ' . $tiers . '.';

        if ($s['max_bonus'] > 0) {
            $text .= ' Up to $' . number_format($s['max_bonus']) . ' per deposit.';
        }

        return $text;
    }

    // short facts shown as chips on the banner
    public static function terms(array $s): array
    {
        $terms = [];

        foreach (collect($s['tiers'])->sortBy('above') as $t) {
            $terms[] = ['icon' => 'ri-percent-line', 'text' => self::pct($t['percent']) . ((float) $t['above'] > 0 ? ' above $' . number_format($t['above']) : ' on any amount')];
        }

        if ($s['min_deposit'] > 0) $terms[] = ['icon' => 'ri-wallet-3-line', 'text' => 'From $' . number_format($s['min_deposit'])];
        if ($s['max_bonus'] > 0) $terms[] = ['icon' => 'ri-shield-line', 'text' => 'Max $' . number_format($s['max_bonus']) . ' bonus'];
        if ($s['first_deposit_only']) $terms[] = ['icon' => 'ri-star-line', 'text' => 'First deposit only'];

        return $terms;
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
