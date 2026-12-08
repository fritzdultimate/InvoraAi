<?php

namespace App\Services\Card;

use App\Enums\CardNetwork;
use App\Enums\LedgerAsset;
use App\Models\CustomSetting;

/**
 * Program-wide card settings, stored in custom_settings and edited from
 * the "Card program" page in the admin panel.
 */
class CardProgram
{
    public const DEFAULTS = [
        'cards.enabled' => '0',
        'cards.program_open' => '1',
        'cards.require_kyc' => '1',
        'cards.require_active_license' => '0',
        'cards.allowed_balances' => 'main,deposit',
        'cards.cancel_until' => 'pending',
        'cards.notice' => '',
        'cards.topup_enabled' => '1',
        'cards.topup_min' => '10',
        'cards.topup_max' => '0',
        'cards.topup_fee_percent' => '0',
        'cards.max_card_balance' => '0',
        'cards.withdraw_enabled' => '1',
        'cards.prefix_visa' => '904170',
        'cards.prefix_mastercard' => '904170',
    ];

    public static function get(string $key): string
    {
        return (string) CustomSetting::get($key, self::DEFAULTS[$key] ?? '');
    }

    // master switch: when off, the Cards section is hidden from users entirely
    public static function isEnabled(): bool
    {
        return self::get('cards.enabled') === '1';
    }

    public static function isOpen(): bool
    {
        return self::get('cards.program_open') === '1';
    }

    public static function requiresKyc(): bool
    {
        return self::get('cards.require_kyc') === '1';
    }

    public static function requiresActiveLicense(): bool
    {
        return self::get('cards.require_active_license') === '1';
    }

    // balances a user may pay the pre-order fee from
    public static function allowedBalances(): array
    {
        $allowed = array_filter(explode(',', self::get('cards.allowed_balances')));

        return collect([LedgerAsset::MAIN, LedgerAsset::DEPOSIT])
            ->filter(fn ($asset) => in_array($asset->value, $allowed))
            ->values()
            ->all();
    }

    // last status at which the user can still cancel: pending, approved or never
    public static function cancelUntil(): string
    {
        return self::get('cards.cancel_until');
    }

    public static function notice(): string
    {
        return self::get('cards.notice');
    }

    public static function topUpEnabled(): bool
    {
        return self::get('cards.topup_enabled') === '1';
    }

    public static function topUpMin(): float
    {
        return (float) self::get('cards.topup_min');
    }

    // 0 = no maximum
    public static function topUpMax(): float
    {
        return (float) self::get('cards.topup_max');
    }

    public static function topUpFeePercent(): float
    {
        return (float) self::get('cards.topup_fee_percent');
    }

    // 0 = no limit on how much a card can hold
    public static function maxCardBalance(): float
    {
        return (float) self::get('cards.max_card_balance');
    }

    public static function withdrawEnabled(): bool
    {
        return self::get('cards.withdraw_enabled') === '1';
    }

    // first 6 digits of new card numbers for this network
    public static function numberPrefix(CardNetwork $network): string
    {
        $prefix = self::get('cards.prefix_'.$network->value);

        return preg_match('/^9\d{5}$/', $prefix) ? $prefix : CardNumberService::PREFIX;
    }
}
