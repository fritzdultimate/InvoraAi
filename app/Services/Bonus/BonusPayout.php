<?php

namespace App\Services\Bonus;

use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Models\CustomSetting;
use App\Models\DailyResidualBonus;
use App\Models\RankBonus;
use App\Services\Wallet\WalletService;

/**
 * Decides how new rank and residual bonuses are paid out.
 * Manual: bonus stays locked until an admin approves it.
 * Auto: bonus is credited straight to the wallet the admin picked.
 * Settings live in custom_settings and are edited from the "Bonus payout" admin page.
 */
class BonusPayout
{
    public const DEFAULTS = [
        'bonuses.rank_mode' => 'manual',
        'bonuses.rank_wallet' => 'deposit',
        'bonuses.residual_mode' => 'manual',
        'bonuses.residual_wallet' => 'deposit',
    ];

    public const WALLETS = [
        'main' => 'Main Balance',
        'deposit' => 'Deposit Balance',
        'referral_bonus' => 'Referral Bonus Balance',
        'locked_balance' => 'Locked Balance',
        'profit' => 'Profit Balance',
    ];

    public static function get(string $key): string
    {
        return (string) CustomSetting::get($key, self::DEFAULTS[$key] ?? '');
    }

    public static function rankIsAuto(): bool
    {
        return self::get('bonuses.rank_mode') === 'auto';
    }

    public static function residualIsAuto(): bool
    {
        return self::get('bonuses.residual_mode') === 'auto';
    }

    public static function rankWallet(): LedgerAsset
    {
        return LedgerAsset::tryFrom(self::get('bonuses.rank_wallet')) ?? LedgerAsset::DEPOSIT;
    }

    public static function residualWallet(): LedgerAsset
    {
        return LedgerAsset::tryFrom(self::get('bonuses.residual_wallet')) ?? LedgerAsset::DEPOSIT;
    }

    public static function creditRankBonus(RankBonus $bonus): void
    {
        WalletService::credit(
            $bonus->user,
            $bonus->amount,
            LedgerReference::RANKBONUS,
            $bonus->id,
            'rank bonus credited automatically',
            self::rankWallet()
        );

        $bonus->update([
            'status' => 'credited',
            'credited_at' => now(),
        ]);
    }

    public static function creditResidualBonus(DailyResidualBonus $bonus): void
    {
        WalletService::credit(
            $bonus->user,
            $bonus->amount,
            LedgerReference::RESIDUALBONUS,
            $bonus->id,
            'daily residual bonus credited automatically',
            self::residualWallet()
        );

        $bonus->update([
            'status' => 'credited',
            'credited_at' => now(),
        ]);
    }
}
