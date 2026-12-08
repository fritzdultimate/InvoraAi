<?php

namespace App\Services\Card;

use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Models\CardOrder;
use App\Models\CardTransaction;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// Money on the card: top-up from the wallet, move back to the wallet, admin credit/debit.
class CardWalletService
{
    // fee charged on top of a top-up
    public function topUpFee(float $amount): float
    {
        return round($amount * CardProgram::topUpFeePercent() / 100, 2);
    }

    public function topUp(CardOrder $card, User $user, float $amount, LedgerAsset $from): CardTransaction
    {
        $amount = round($amount, 2);

        $txn = DB::transaction(function () use ($card, $user, $amount, $from) {
            [$card, $user] = $this->lock($card, $user);

            if (! CardProgram::topUpEnabled()) {
                throw new CardOrderException('Card top-ups are paused at the moment.');
            }

            $this->checkUsable($card);

            if (! in_array($from, CardProgram::allowedBalances(), true)) {
                throw new CardOrderException('You cannot top up from that balance.');
            }

            if ($amount < CardProgram::topUpMin()) {
                throw new CardOrderException('The minimum top-up is $'.number_format(CardProgram::topUpMin(), 2).'.');
            }

            if (CardProgram::topUpMax() > 0 && $amount > CardProgram::topUpMax()) {
                throw new CardOrderException('The maximum top-up is $'.number_format(CardProgram::topUpMax(), 2).'.');
            }

            if (CardProgram::maxCardBalance() > 0 && (float) $card->balance + $amount > CardProgram::maxCardBalance()) {
                throw new CardOrderException('A card can hold at most $'.number_format(CardProgram::maxCardBalance(), 2).'.');
            }

            $fee = $this->topUpFee($amount);
            $total = $amount + $fee;

            if ((float) WalletService::getBalance($user, $from->value) < $total) {
                throw new CardOrderException('Your '.strtolower($from->label()).' is too low for this top-up.');
            }

            $ledger = WalletService::debit(
                $user,
                $total,
                LedgerReference::CARD_TOPUP,
                $card->id,
                "Card top-up {$card->reference}".($fee > 0 ? ' (incl. $'.number_format($fee, 2).' fee)' : ''),
                $from
            );

            return $this->record($card, 'topup', $amount, $fee, 'Top-up from '.strtolower($from->label()), $from->value, $ledger->id);
        });

        $this->tellUser($card, 'Card topped up', '$'.number_format($txn->amount, 2)." was added to your {$card->card_name}.");

        return $txn;
    }

    // card money back to the main balance
    public function withdraw(CardOrder $card, User $user, float $amount): CardTransaction
    {
        $amount = round($amount, 2);

        $txn = DB::transaction(function () use ($card, $user, $amount) {
            [$card, $user] = $this->lock($card, $user);

            if (! CardProgram::withdrawEnabled()) {
                throw new CardOrderException('Moving money off the card is paused at the moment.');
            }

            $this->checkUsable($card);

            if ($amount <= 0 || $amount > (float) $card->balance) {
                throw new CardOrderException('Enter an amount up to your card balance of $'.number_format($card->balance, 2).'.');
            }

            $ledger = WalletService::credit(
                $user,
                $amount,
                LedgerReference::CARD_WITHDRAWAL,
                $card->id,
                "Moved from card {$card->reference}",
                LedgerAsset::MAIN
            );

            return $this->record($card, 'withdrawal', -$amount, 0, 'Moved to main balance', LedgerAsset::MAIN->value, $ledger->id);
        });

        $this->tellUser($card, 'Money moved to your wallet', '$'.number_format($amount, 2)." from your {$card->card_name} is now in your main balance.");

        return $txn;
    }

    // admin credit or debit straight on the card, no wallet involved
    public function adjust(CardOrder $card, string $type, float $amount, string $description, User $admin): CardTransaction
    {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($card, $type, $amount, $description, $admin) {
            $card = CardOrder::whereKey($card->id)->lockForUpdate()->firstOrFail();

            if ($amount <= 0) {
                throw new CardOrderException('Enter an amount above zero.');
            }

            if ($type === 'debit' && $amount > (float) $card->balance) {
                throw new CardOrderException('The card only has $'.number_format($card->balance, 2).'.');
            }

            return $this->record($card, $type, $type === 'debit' ? -$amount : $amount, 0, $description, null, null, $admin->id);
        });
    }

    // empties the card into the main balance, no matter the card status (used when a card is deleted)
    public function returnBalance(CardOrder $card, string $description): ?CardTransaction
    {
        $amount = round((float) $card->balance, 2);

        if ($amount <= 0) return null;

        $ledger = WalletService::credit($card->user, $amount, LedgerReference::CARD_WITHDRAWAL, $card->id, $description, LedgerAsset::MAIN);

        return $this->record($card, 'withdrawal', -$amount, 0, 'Returned to main balance (card closed)', LedgerAsset::MAIN->value, $ledger->id);
    }

    public function freeze(CardOrder $card, ?string $reason): void
    {
        $card->update(['frozen_at' => now(), 'frozen_reason' => $reason]);

        $this->tellUser($card, 'Card frozen', "Your {$card->card_name} has been frozen.".($reason ? " Reason: {$reason}" : ''));
    }

    public function unfreeze(CardOrder $card): void
    {
        $card->update(['frozen_at' => null, 'frozen_reason' => null]);

        $this->tellUser($card, 'Card unfrozen', "Your {$card->card_name} is active again.");
    }

    protected function lock(CardOrder $card, User $user): array
    {
        $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        $card = CardOrder::whereKey($card->id)->lockForUpdate()->firstOrFail();

        if ($card->user_id !== $user->id) {
            throw new CardOrderException('Card not found.');
        }

        return [$card, $user];
    }

    protected function checkUsable(CardOrder $card): void
    {
        if ($card->isFrozen()) {
            throw new CardOrderException('This card is frozen.');
        }

        if (! $card->isUsable()) {
            throw new CardOrderException('This card is not active yet.');
        }
    }

    // $amount is signed: positive adds to the card, negative takes from it
    protected function record(CardOrder $card, string $type, float $amount, float $fee, string $description, ?string $wallet, ?int $ledgerId, ?int $adminId = null): CardTransaction
    {
        $balance = round((float) $card->balance + $amount, 2);

        $card->update(['balance' => $balance]);

        return CardTransaction::create([
            'card_order_id' => $card->id,
            'user_id' => $card->user_id,
            'type' => $type,
            'amount' => abs($amount),
            'fee' => $fee,
            'balance_after' => $balance,
            'description' => $description,
            'wallet' => $wallet,
            'ledger_id' => $ledgerId,
            'admin_id' => $adminId,
        ]);
    }

    protected function tellUser(CardOrder $card, string $title, string $text): void
    {
        try {
            NotificationService::createForUser($card->user, [
                'title' => $title,
                'message' => $text,
                'meta' => ['url' => route('cards.order', $card)],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Card notification failed', ['card' => $card->reference, 'error' => $e->getMessage()]);
        }
    }
}
