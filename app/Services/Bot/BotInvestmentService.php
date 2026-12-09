<?php

namespace App\Services\Bot;

use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Models\Bot;
use App\Models\BotInvestment;
use App\Models\BotLicense;
use App\Models\User;
use App\Services\DepositService;
use App\Enums\BotInvestmentStatus;
use App\Models\BotLicenseUpgrade;
use App\Models\BotTermination;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;

class BotInvestmentService {
    public static function create($user, Bot $bot, $license, float $amount) {
        if (!$license->isActive()) {
            throw new \Exception('License not active.');
        }

        if ($amount < $bot->min_amount || $amount > $bot->max_amount) {
            throw new \Exception('Amount outside allowed range.');
        }

        return DB::transaction(function () use ($user, $bot, $license, $amount) {

            // Deduct from wallet
            $user->decrement('balance', $amount);

            WalletService::debit(
                $user,
                $amount,
                LedgerReference::BOT_INVESTMENT,
                $user->id,
                'Bot investment'
            );

            return BotInvestment::create([
                'user_id' => $user->id,
                'bot_id' => $bot->id,
                'bot_license_id' => $license->id,
                'amount' => $amount,
                'started_at' => now(),
                'matures_at' => now()->addDays($bot->lock_days),
                'status' => BotInvestmentStatus::ACTIVE,
            ]);
        });
    }

    public static function terminate(BotTermination $termination) { 

        $investment = $termination->botInvestment;

        if ($investment->status !== BotInvestmentStatus::TERMINATIONREQUEST) {
            throw new \Exception('Investment cannot be terminated. Investment is ' . $investment->status->value);
        }

        return DB::transaction(function () use ($investment, $termination) {

            $bot = $investment->bot;


            $amount = (string) $investment->amount;
            $penaltyPercent = (string) $bot->early_withdrawal_penalty_percent;

            // Calculate penalty
            $penalty = bcdiv(
                bcmul($amount, $penaltyPercent, 12),
                '100',
                8
            );

            // Calculate final return
            $finalReturn = bcsub($amount, $penalty, 8);

            WalletService::debit(
                $investment->user,
                $finalReturn,
                LedgerReference::BOT_TERMINATION,
                $investment->id,
                'Bot termination',
                LedgerAsset::LOCKEDBALANCE
            );

            WalletService::debit(
                $investment->user,
                $penalty,
                LedgerReference::BOT_TERMINATION_FEE,
                $investment->id,
                'bot termination fee',
                LedgerAsset::LOCKEDBALANCE
            );

            WalletService::credit(
                $investment->user,
                $finalReturn,
                LedgerReference::BOT_TERMINATION,
                $investment->id,
                'bot termination',
                LedgerAsset::MAIN
            );

            $investment->update([
                'status' => BotInvestmentStatus::TERMINATED,
                'is_early_terminated' => true,
            ]);

            $termination->update([
                'terminated_at' => now()
            ]);

            return $finalReturn;
        });
    }

    public static function deny(BotTermination $termination) { 

        $investment = $termination->botInvestment;

        if ($termination->terminated_at !== null || $investment->status !== BotInvestmentStatus::TERMINATIONREQUEST) {
            throw new \Exception('Only pending termination requests can be cancelled. Investment is ' . $investment->status->value);
        }

        return DB::transaction(function () use ($investment, $termination) {
            // back to running; it earns again from the next cycle, nothing is back-paid
            $investment->update([
                'status' => BotInvestmentStatus::ACTIVE,
                'next_cycle_at' => now()->addHours($investment->bot->payout_interval_hours),
            ]);

            // soft delete keeps the request on record
            $termination->delete();
        });
    }

    public static function adminTerminate(BotInvestment $investment) {

        if ($investment->status === BotInvestmentStatus::COMPLETED) {
            throw new \Exception('Investment cannot be terminated. Investment is ' . $investment->status->value);
        }

        return DB::transaction(function () use ($investment) {

            $bot = $investment->bot;

            $penaltyPercent = $bot->early_withdrawal_penalty_percent;

            $penalty = $investment->amount * ($penaltyPercent / 100);

            $finalReturn = $investment->amount - $penalty;

            WalletService::debit(
                $investment->user,
                $finalReturn,
                LedgerReference::BOT_TERMINATION,
                $investment->id,
                'Bot investment termination from admin',
                LedgerAsset::LOCKEDBALANCE
            );

            WalletService::debit(
                $investment->user,
                $penalty,
                LedgerReference::BOT_TERMINATION_FEE,
                $investment->id,
                'bot investment termination from admin fee',
                LedgerAsset::LOCKEDBALANCE
            );

            WalletService::credit(
                $investment->user,
                $finalReturn,
                LedgerReference::BOT_TERMINATION,
                $investment->id,
                'bot investment termination from admin',
                LedgerAsset::MAIN
            );

            $investment->update([
                'status' => BotInvestmentStatus::TERMINATED,
                'is_early_terminated' => true,
            ]);

            return $finalReturn;
        });
    }

    public static function refundToWallet($investment, $walletType, $amount) {
        WalletService::debit(
            $investment->user,
            $amount,
            LedgerReference::BOT_INVESTMENT_STOPPED,
            $investment->id,
            'Bot investment stopped from admin',
            LedgerAsset::LOCKEDBALANCE
        );

            WalletService::credit(
                $investment->user,
                $amount,
                LedgerReference::BOT_INVESTMENT_STOPPED,
                $investment->id,
                'bot investment stopped from admin',
                LedgerAsset::from($walletType)
            );

            $investment->update([
                'status' => BotInvestmentStatus::COMPLETED,
                'matures_at' => now(),
            ]);
    }

    public static function customAdjustment($investment, $walletType, $amount, $debitLocked) {
        if($debitLocked) {
            WalletService::debit(
                $investment->user,
                $amount,
                LedgerReference::BOT_INVESTMENT_STOPPED,
                $investment->id,
                'Bot investment stopped from admin',
                LedgerAsset::LOCKEDBALANCE
            );
        }

            WalletService::credit(
                $investment->user,
                $amount,
                LedgerReference::BOT_INVESTMENT_STOPPED,
                $investment->id,
                'bot investment stopped from admin',
                LedgerAsset::from($walletType)
            );

            $investment->update([
                'status' => BotInvestmentStatus::COMPLETED,
                'matures_at' => now(),
            ]);
    }

    /**
     * What a license upgrade will do: the running investments that move to the new bot,
     * and the top-up each one needs to reach the new bot's minimum.
     */
    public static function upgradePlan(BotLicense $license, Bot $bot): array {
        $rows = BotInvestment::where('bot_license_id', $license->id)
            ->where('user_id', $license->user_id)
            ->where('status', BotInvestmentStatus::ACTIVE)
            ->where('matures_at', '>', now())
            ->orderBy('id')
            ->get()
            ->map(function (BotInvestment $investment) use ($bot) {
                $short = (float) $bot->min_amount - (float) $investment->amount;

                return [
                    'investment' => $investment,
                    // rounded up to the cent so the new amount never lands just under the minimum
                    'top_up' => $short > 0 ? ceil(round($short * 100, 6)) / 100 : 0.0,
                ];
            });

        $fee = (float) $bot->price;
        $topUp = round($rows->sum('top_up'), 2);

        return [
            'rows' => $rows,
            'fee' => $fee,
            'top_up' => $topUp,
            'total' => round($fee + $topUp, 2),
        ];
    }

    // how much of the plan the chosen balance can't cover (0 = enough)
    public static function upgradeShortfall(User $user, string $asset, array $plan): float {
        $main = (float) WalletService::getBalance($user, LedgerAsset::MAIN->value);

        if ($asset !== 'deposit') {
            return max(0, round($plan['total'] - $main, 2));
        }

        // the fee comes from the deposit balance, top-ups use the bonus balance first, then the deposit balance
        $deposit = (float) WalletService::getBalance($user, LedgerAsset::DEPOSIT->value);
        $bonus = (float) WalletService::getBalance($user, LedgerAsset::DEPOSITBONUSBALANCE->value);

        return max(0, round($plan['fee'] - $deposit, 2), round($plan['total'] - $deposit - $bonus, 2));
    }

    /**
     * Upgrades the license to a higher bot. Running investments are never closed:
     * they move to the new bot with their dates unchanged, topped up to the new
     * minimum from the same balance that pays the fee. Returns how many moved.
     */
    public static function upgrade($license, $bot, $asset): int {
        return DB::transaction(function () use ($license, $bot, $asset) {
            $user = User::whereKey($license->user_id)->lockForUpdate()->firstOrFail();
            $license = BotLicense::whereKey($license->id)->lockForUpdate()->firstOrFail();
            $fromBot = $license->bot;

            $plan = self::upgradePlan($license, $bot);
            $wallet = $asset === 'deposit' ? LedgerAsset::DEPOSIT : LedgerAsset::MAIN;

            if ($short = self::upgradeShortfall($user, $asset, $plan)) {
                throw new \Exception('Your ' . strtolower($wallet->label()) . ' is $' . number_format($short, 2)
                    . ' short of the upgrade total. Please top up your balance and try again.');
            }

            WalletService::debit($user, $bot->price, LedgerReference::LICENSE_UPGRADE, $license->id, 'license upgrade', $wallet);

            foreach ($plan['rows'] as $row) {
                $investment = BotInvestment::whereKey($row['investment']->id)->lockForUpdate()->firstOrFail();
                $topUp = $row['top_up'];
                $realMoney = $topUp;

                if ($topUp > 0) {
                    if ($wallet === LedgerAsset::DEPOSIT) {
                        $realMoney = DepositService::debitForInvestment($user, $topUp)['from_deposit'];
                    } else {
                        WalletService::debit($user, $topUp, LedgerReference::BOT_INVESTMENT, $investment->id, "top-up to move investment {$investment->code} to {$bot->name}", LedgerAsset::MAIN);
                    }

                    WalletService::credit($user, $topUp, LedgerReference::BOT_INVESTMENT, $investment->id, "locked investment top-up ({$investment->code}, license upgrade)", LedgerAsset::LOCKEDBALANCE);
                }

                $investment->update([
                    'bot_id' => $bot->id,
                    'moved_from_bot_id' => $fromBot->id,
                    'moved_at' => now(),
                    'amount' => bcadd((string) $investment->amount, (string) $topUp, 8),
                    'capital' => bcadd((string) $investment->capital, (string) $topUp, 8),
                    'referral_eligible_amount' => bcadd((string) ($investment->referral_eligible_amount ?? 0), (string) $realMoney, 8),
                ]);
            }

            BotLicenseUpgrade::create([
                'bot_license_id' => $license->id,
                'user_id' => $user->id,
                'from_bot_id' => $fromBot->id,
                'to_bot_id' => $bot->id,
                'price_paid' => $bot->price,
                'status' => 'upgraded'
            ]);

            $license->update([
                'bot_id' => $bot->id,
                'starts_at' => now(),
                'expires_at' => now()->addDays($bot->license_duration_days),
                'status' => 'active'
            ]);

            return $plan['rows']->count();
        });
    }

}
