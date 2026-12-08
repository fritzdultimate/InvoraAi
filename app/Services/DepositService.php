<?php

namespace App\Services;

use App\Enums\DepositStatus;
use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Mail\AdminAlertMail;
use App\Mail\DepositApprovedMail;
use App\Mail\DepositExpiredMail;
use App\Models\CustomSetting;
use App\Models\Deposit;
use App\Models\User;
use App\Models\WalletLedger;
use App\Services\Bonus\MatchingBonus;
use App\Services\Wallet\WalletService;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;


class DepositService {

    private const SETTLED_STATUSES = [
        DepositStatus::FINISHED,
        DepositStatus::PARTIALLYPAID,
    ];

    
    public static function applyPaymentUpdate(Deposit $deposit, array $data): void {
        $newStatus = DepositStatus::tryFrom($data['payment_status'] ?? '');

        if (! $newStatus) {
            Log::warning('NOWPayments webhook: unrecognized payment_status, ignoring.', [
                'deposit_id' => $deposit->id,
                'payment_status' => $data['payment_status'] ?? null,
            ]);

            return;
        }

        $deposit->status = $newStatus;
        $deposit->meta = $data;
        $deposit->save();

        // Already credited once — never credit the same deposit twice,
        // no matter how many more IPN updates NOWPayments sends for it.
        if ($deposit->received_at) {
            return;
        }

        if (! in_array($newStatus, self::SETTLED_STATUSES, true)) {
            return;
        }

        $isPartial = $newStatus === DepositStatus::PARTIALLYPAID;
        $receivedUsd = self::receivedUsdFromPayload($data, $deposit);

        $deposit->update([
            'received_at' => now(),
            'actually_paid' => $receivedUsd,
        ]);

        if ($receivedUsd <= 0) {
            Log::warning('NOWPayments webhook: settled deposit resolved to $0 received, nothing credited.', [
                'deposit_id' => $deposit->id,
                'payment_status' => $newStatus->value,
                'payload' => $data,
            ]);

            return;
        }

        self::creditAndNotify($deposit, $receivedUsd, $isPartial);
    }

  
    private static function receivedUsdFromPayload(array $data, Deposit $deposit): float {
        // $outcomeAmount = (float) ($data['outcome_amount'] ?? 0);
        // $outcomeCurrency = (string) ($data['outcome_currency'] ?? '');

        // if ($outcomeAmount > 0) {
        //     return $outcomeAmount;
        // }

        return self::receivedUsdFromRatio($data, $deposit);
    }

    
    private static function isUsdPeggedCurrency(string $currency): bool {
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $currency));

        if ($normalized === '') {
            return false;
        }

        foreach (['usdt', 'usdc', 'busd', 'usdp', 'tusd', 'dai', 'usd'] as $stablecoin) {
            if (str_starts_with($normalized, $stablecoin)) {
                return true;
            }
        }

        return false;
    }

   
    private static function receivedUsdFromRatio(array $data, Deposit $deposit): float {
        $priceAmountUsd = (float) ($data['price_amount'] ?? $deposit->amount); //515
        $payAmountCrypto = (float) ($data['pay_amount'] ?? 0); //0.00670198
        $actuallyPaidCrypto = (float) ($data['actually_paid'] ?? 0); //0.00670754

        if ($payAmountCrypto <= 0 || $actuallyPaidCrypto <= 0) {
            return 0.0;
        }

        $fulfilledRatio = $actuallyPaidCrypto / $payAmountCrypto; // 1.0008296056

        return $priceAmountUsd * $fulfilledRatio; //515.42724687
    }

    
    public static function creditAndNotify(Deposit $deposit, float $usdAmount, bool $isPartial = false): float {
        $user = $deposit->user()->lockForUpdate()->first();

        WalletService::credit(
            $user,
            $usdAmount,
            LedgerReference::DEPOSIT,
            $deposit->id,
            $isPartial ? 'Partial deposit received' : 'Deposit received',
            LedgerAsset::DEPOSIT
        );

        try {
            ReferralBonusService::distributeForDeposit($deposit, $usdAmount);
        } catch (\Throwable $e) {
            report($e);
        }

        $bonus = self::depositBonus($deposit);
        self::matchingDepositBonus($deposit, $isPartial);


        if(!$deposit->or) {
            Mail::to($deposit->user->email)->send(new DepositApprovedMail(
                $usdAmount,
                $deposit->reference,
                $deposit->currency,
                now()->format('l, d F Y • h:i A'),
                'https://invora.ai/dashboard',
                $bonus,
                $isPartial ? $deposit->amount : null
            ));

            AdminNotifier::notify(new AdminAlertMail(
                subjectLine: $isPartial ? 'Partial Deposit Received ⚠️' : 'Deposit Approved ✅',
                badge: $isPartial ? 'PARTIAL DEPOSIT' : 'DEPOSIT APPROVED',
                badgeColor: $isPartial ? 'warning' : 'success',
                heading: $isPartial ? 'A deposit was only partially paid' : 'A deposit was credited',
                intro: $isPartial
                    ? "{$deposit->user->email} paid less than requested — only the received amount was credited. Review if follow-up is needed."
                    : "{$deposit->user->email}'s deposit has been credited.",
                rows: [
                    'User' => $deposit->user->email,
                    'Reference' => $deposit->reference,
                    'Requested' => '$' . number_format($deposit->amount, 2),
                    'Credited' => '$' . number_format($usdAmount, 2),
                    'Currency' => strtoupper($deposit->currency),
                    'Deposit ID' => (string) $deposit->id,
                ],
                url: url('/admin/deposits'),
                ctaLabel: 'View Deposit'
            ));
        }

        if($deposit->or) {
            $depositx = Deposit::create([
                'user_id' => $deposit->user->id,
                'currency' => $deposit->currency,
                'amount' => $deposit->amount,
                'status' => DepositStatus::WAITING,
                'narration' => $deposit->narration,
                'reference' => generate_deposit_reference()
            ]);
            $invoice = NowPaymentsService::createInvoice($depositx);

            $depositx->nowpayments_invoice_id = $invoice['payment_id'] ?? null;
            $depositx->meta = $invoice;
            $depositx->address = $invoice['pay_address'];
            $depositx->save();

            $ref = $deposit->reference;
            $cur = $deposit->currency;
            $amount = $deposit->amount;
            $deposit->delete();

            Mail::to('fritzdultimate@gmail.com')->send(new DepositApprovedMail(
                $usdAmount,
                $ref,
                $cur,
                now()->format('l, d F Y • h:i A'),
                'https://invora.ai/dashboard',
                $bonus,
                $isPartial ? $amount : null
            ));
        }

        return 0.0;
    }

    public static function matchingDepositBonus($deposit, bool $isPartial = false) {
        $settings = MatchingBonus::settings();
        if (MatchingBonus::skipReason($deposit, $settings, $isPartial) !== null) return;

        // idempotency guard in case this runs twice for the same deposit
        $alreadyMatched = WalletLedger::where('reference_type', LedgerReference::MATCHINGDEPOSITBONUS)
            ->where('reference_id', $deposit->id)
            ->exists();
        if ($alreadyMatched) return;

        $pct = MatchingBonus::percentFor((float) $deposit->actually_paid, $settings['tiers']);
        if ($pct <= 0) return;

        $bonus = (float) bcmul((string) $deposit->actually_paid, bcdiv((string) $pct, '100', 8), 8);

        if ($settings['max_bonus'] > 0 && $bonus > $settings['max_bonus']) {
            $bonus = $settings['max_bonus'];
        }

        if ($bonus <= 0) return;

        $pctLabel = rtrim(rtrim(number_format($pct, 2), '0'), '.');

        WalletService::credit(
            $deposit->user,
            $bonus,
            LedgerReference::MATCHINGDEPOSITBONUS,
            $deposit->id,
            "matching deposit bonus ({$pctLabel}%)",
            LedgerAsset::DEPOSITBONUSBALANCE
        );

        NotificationService::createForUser($deposit->user, [
            'title' => 'Matching Deposit Bonus Received 🎉',
            'message' => "You received a {$pctLabel}% matching bonus on your deposit!",
        ]);

        return $bonus;
    }

    public static function depositBonus($deposit) {
        $hasReceivedBonus = WalletLedger::where('user_id', $deposit->user_id)
            ->where('reference_type', LedgerReference::DEPOSITBONUS)
            ->exists();

        if ($hasReceivedBonus) {
            return 0;
        }


        if ($deposit->bonus > 0) {
            // return $deposit->bonus;
            return 0.0;
        }
        $bonus = (float) CustomSetting::get('deposit_bonus', 0);
        $bonusDuration = (int) CustomSetting::get('deposit_bonus_duration_days', 0);

        if($bonus <= 0) return 0.0;

        $deposit->update([
            'bonus' => $bonus,
            // 'bonus_expires_at' => now()->addDays($bonusDuration),
        ]);

        WalletService::credit(
            $deposit->user,
            $bonus,
            LedgerReference::DEPOSITBONUS,
            $deposit->id,
            "deposit received",
            LedgerAsset::DEPOSITBONUSBALANCE
        );

        NotificationService::createForUser($deposit->user, [
            'title' => 'Deposit Bonus Received 🎉',
            'message' => 'You have received your deposit bonus! Check your balance to see the updated amount.',
        ]);

        return $deposit->bonus;
    }

    
    public static function markAsFinished(Deposit $deposit, ?float $creditAmount = null) {
        if ($deposit->status === DepositStatus::FINISHED) {
            throw new Halt('Deposit already processed.');
        }
        if (in_array($deposit->status, [DepositStatus::FINISHED, DepositStatus::CANCELLED, DepositStatus::FAILED, DepositStatus::EXPIRED], true)) {
            throw new Halt('This deposit cannot be approved.');
        }

        $requestedAmount = (float) $deposit->amount;
        $creditAmount = $creditAmount ?? $requestedAmount;

        if ($creditAmount <= 0) {
            throw new Halt('Amount to credit must be greater than zero.');
        }

        
        if (bccomp((string) $creditAmount, (string) $requestedAmount, 2) === 1) {
            throw new Halt('Amount to credit cannot exceed the requested amount ($' . number_format($requestedAmount, 2) . ').');
        }

        $isPartial = bccomp((string) $creditAmount, (string) $requestedAmount, 2) === -1;

        DB::transaction(function() use ($deposit, $creditAmount, $isPartial) {
            $deposit->update([
                'status' => $isPartial ? DepositStatus::PARTIALLYPAID : DepositStatus::FINISHED,
                'received_at' => $deposit->received_at ?? now(),
                'actually_paid' => $creditAmount
            ]);

            self::creditAndNotify($deposit, $creditAmount, $isPartial);
        });
    }

    public static function debitForInvestment(User $user, float $amount): array {
        return DB::transaction(function () use ($user, $amount) {
            $remaining = $amount;
            $fromBonus = 0.0;

            $bonusBalance = $user->getBalance(LedgerAsset::DEPOSITBONUSBALANCE);

            if ($bonusBalance > 0) {
                $fromBonus = min($bonusBalance, $remaining);

                WalletService::debit(
                    $user,
                    $fromBonus,
                    LedgerReference::BOT_INVESTMENT,
                    null,
                    'investment debit (bonus balance)',
                    LedgerAsset::DEPOSITBONUSBALANCE
                );

                $remaining -= $fromBonus;
            }

            if ($remaining > 0) {
                $depositBalance = $user->getBalance(LedgerAsset::DEPOSIT);

                if ($depositBalance < $remaining) {
                    throw new \Exception('Insufficient balance.');
                }

                WalletService::debit(
                    $user,
                    $remaining,
                    LedgerReference::BOT_INVESTMENT,
                    null,
                    'investment debit (main balance)',
                    LedgerAsset::DEPOSIT
                );
            }

            return [
                'from_bonus' => $fromBonus,
                'from_deposit' => $remaining, // real money
            ];
        });
    }

    public static function expireOldDeposits(): void {
        $deposits = Deposit::whereIn('status', [
                DepositStatus::PENDING,
                DepositStatus::WAITING
            ])
            ->where('created_at', '<', now()->subMinutes(90))
            ->get();

        foreach ($deposits as $deposit) {
            DB::transaction(function() use ($deposit) {
                $deposit->update([
                    'status' => DepositStatus::EXPIRED
                ]);

                Mail::to($deposit->user->email)->send(new DepositExpiredMail(
                    $deposit->amount,
                    $deposit->reference,
                    $deposit->currency,
                    now()->format('l, d F Y • h:i A'),
                    'https://invora.ai/dashboard',
                ));

            });

        }
    }
}
