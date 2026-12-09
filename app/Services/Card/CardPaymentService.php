<?php

namespace App\Services\Card;

use App\Enums\CardOrderStatus;
use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Models\CardOrder;
use App\Models\CardPayment;
use App\Services\NotificationService;
use App\Services\NowPaymentsService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Card pre-order fees are paid with a fresh crypto payment through NOWPayments.
 * Updates come in through the webhook, and the order page also checks the API
 * while the customer is watching, so the status moves even if a webhook is late.
 */
class CardPaymentService
{
    public const WINDOW_MINUTES = 30;
    public const CHECK_EVERY_SECONDS = 15;

    public function __construct(protected NowPaymentsService $gateway) {}

    // coins the customer can pay with, as NOWPayments codes (e.g. usdttrc20)
    public function coins(): array
    {
        return $this->gateway->cachedCurrencies();
    }

    // one option per coin + network for the pickers, e.g. USDT · TRC20
    public function coinOptions(): array
    {
        return collect($this->coins())
            ->flatMap(fn ($coin) => collect($coin['networks'] ?? [])->map(fn ($net) => [
                'code' => strtolower($net['raw']),
                'symbol' => $coin['currency'],
                'name' => $coin['label'],
                'network' => $net['network'] === 'mainnet' ? null : $net['label'],
                'icon' => 'cryptocurrency-color:'.strtolower($coin['currency']),
            ]))
            ->values()
            ->all();
    }

    public function coinCodes(): array
    {
        return collect($this->coins())->flatMap(fn ($c) => $c['raw_entries'] ?? [])->map(fn ($r) => strtolower($r))->all();
    }

    // opens a payment for the order's fee and puts the order in "awaiting payment"
    public function start(CardOrder $order, string $coin): CardPayment
    {
        $coin = strtolower($coin);

        try {
            $res = $this->gateway->createPayment([
                'price_amount' => (float) $order->fee,
                'price_currency' => 'usd',
                'pay_currency' => $coin,
                'order_id' => $order->reference,
                'order_description' => "Invora card pre-order {$order->reference} ({$order->card_name})",
                'ipn_callback_url' => route('webhooks.nowpayments.cards'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Card payment could not be created', ['order' => $order->reference, 'error' => $e->getMessage()]);
            throw new CardOrderException('We could not open a payment with that coin right now. Try again or pick another coin.');
        }

        if (empty($res['payment_id']) || empty($res['pay_address']) || empty($res['pay_amount'])) {
            Log::warning('Card payment response incomplete', ['order' => $order->reference, 'response' => $res]);
            throw new CardOrderException('The payment provider did not return a wallet address. Try another coin.');
        }

        $payment = CardPayment::create([
            'card_order_id' => $order->id,
            'user_id' => $order->user_id,
            'payment_id' => (string) $res['payment_id'],
            'status' => $res['payment_status'] ?? 'waiting',
            'price_amount' => $order->fee,
            'pay_currency' => strtolower($res['pay_currency'] ?? $coin),
            'pay_amount' => $res['pay_amount'],
            'pay_address' => $res['pay_address'],
            'payin_extra_id' => $res['payin_extra_id'] ?? null,
            'expires_at' => now()->addMinutes(self::WINDOW_MINUTES),
            'checked_at' => now(),
            'meta' => $res,
        ]);

        $order->update(['status' => CardOrderStatus::AWAITING_PAYMENT, 'payment_currency' => $payment->pay_currency]);

        return $payment;
    }

    // asks NOWPayments for the latest status, at most every CHECK_EVERY_SECONDS
    public function refresh(CardPayment $payment, bool $force = false): CardPayment
    {
        if ($payment->settled_at || $payment->isDead()) {
            return $payment;
        }

        if (! $force && $payment->checked_at && $payment->checked_at->gt(now()->subSeconds(self::CHECK_EVERY_SECONDS))) {
            return $payment;
        }

        try {
            $data = $this->gateway->getPaymentStatus($payment->payment_id);
        } catch (\Throwable $e) {
            $payment->forceFill(['checked_at' => now()])->save();
            Log::info('Card payment status check failed', ['payment' => $payment->payment_id, 'error' => $e->getMessage()]);

            return $payment;
        }

        return $this->apply($payment, $data);
    }

    /**
     * Applies a status update (webhook or API check).
     * A finished payment pays the order; if the order no longer needs it
     * (already paid, cancelled, deleted) the money goes to the main balance instead.
     */
    public function apply(CardPayment $payment, array $data): CardPayment
    {
        $outcome = null;

        $payment = DB::transaction(function () use ($payment, $data, &$outcome) {
            $payment = CardPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $order = CardOrder::withTrashed()->whereKey($payment->card_order_id)->lockForUpdate()->firstOrFail();

            $status = (string) ($data['payment_status'] ?? $payment->status);

            $payment->fill([
                'status' => $status,
                'actually_paid' => $data['actually_paid'] ?? $payment->actually_paid,
                'checked_at' => now(),
                'meta' => $data,
            ]);

            if (in_array($status, ['finished', 'partially_paid'])) {
                $payment->received_usd = $this->receivedUsd($payment);
            }

            $payment->save();

            if ($payment->settled_at || $payment->credited_at) {
                return $payment;
            }

            if ($status === 'finished') {
                $payment->update(['settled_at' => now()]);

                if (! $order->isPaid() && $order->status->isUnpaid() && ! $order->trashed()) {
                    $order->update([
                        'status' => CardOrderStatus::PENDING,
                        'paid_at' => now(),
                        'payment_currency' => $payment->pay_currency,
                    ]);
                    $outcome = 'paid';
                } else {
                    $this->creditToBalance($payment, $order, 'Card payment received after the order closed');
                    $outcome = 'credited';
                }
            } elseif (in_array($status, CardPayment::DEAD) && $order->status === CardOrderStatus::AWAITING_PAYMENT && $order->latestPayment?->id === $payment->id) {
                $order->update(['status' => CardOrderStatus::PAYMENT_EXPIRED]);
            }

            return $payment;
        });

        $order = $payment->order;

        if ($outcome === 'paid') {
            $service = app(CardOrderService::class);
            $service->tellUser($order, 'Payment received', 'We received your '.$payment->coin()." payment for the {$order->card_name}. Your pre-order is now under review.");
            $service->tellAdmins($order);
        }

        if ($outcome === 'credited') {
            $this->notify($order, 'Payment added to your balance', 'A '.$payment->coin().' payment of $'.number_format($payment->received_usd, 2)." for {$order->reference} arrived after the order was closed, so it was added to your main balance.");
        }

        return $payment;
    }

    // admin confirms the fee by hand (e.g. checked on the NOWPayments dashboard)
    public function markPaid(CardOrder $order, string $note): CardOrder
    {
        $order = DB::transaction(function () use ($order, $note) {
            $order = CardOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->isPaid() || ! $order->status->isUnpaid()) {
                throw new CardOrderException('This order is not waiting for payment.');
            }

            $order->update([
                'status' => CardOrderStatus::PENDING,
                'paid_at' => now(),
                'admin_note' => trim(($order->admin_note ? $order->admin_note."\n" : '').'Marked as paid by admin: '.$note),
            ]);

            // the latest attempt is now accounted for, don't credit it again later
            $order->latestPayment?->update(['settled_at' => now()]);

            return $order;
        });

        $service = app(CardOrderService::class);
        $service->tellUser($order, 'Payment confirmed', "Your payment for the {$order->card_name} has been confirmed. Your pre-order is now under review.");

        return $order;
    }

    // money from part-payments that never completed goes back to the main balance (used when an unpaid order closes)
    public function creditPartials(CardOrder $order): float
    {
        $total = 0;

        $order->payments()
            ->whereNull('settled_at')
            ->whereNull('credited_at')
            ->where('received_usd', '>', 0)
            ->lockForUpdate()
            ->get()
            ->each(function (CardPayment $payment) use ($order, &$total) {
                $this->creditToBalance($payment, $order, 'Part payment returned');
                $total += (float) $payment->received_usd;
            });

        return $total;
    }

    // marks orders whose payment window has passed with nothing sent
    public function expireStale(): int
    {
        $count = 0;

        CardOrder::where('status', CardOrderStatus::AWAITING_PAYMENT->value)
            ->with('latestPayment')
            ->get()
            ->each(function (CardOrder $order) use (&$count) {
                $payment = $order->latestPayment;

                if (! $payment || ! $payment->expires_at || $payment->expires_at->gt(now()->subMinutes(5))) {
                    return;
                }

                $payment = $this->refresh($payment, true);

                // keep the order open while money is on its way or partly sent
                if ($payment->isDead() || ($payment->status === 'waiting' && (float) $payment->actually_paid <= 0)) {
                    if ($order->fresh()->status === CardOrderStatus::AWAITING_PAYMENT) {
                        $order->update(['status' => CardOrderStatus::PAYMENT_EXPIRED]);
                        $count++;
                    }
                }
            });

        return $count;
    }

    protected function creditToBalance(CardPayment $payment, CardOrder $order, string $why): void
    {
        $amount = round((float) $payment->received_usd, 2);

        if ($amount <= 0) {
            $payment->update(['credited_at' => now()]);
            return;
        }

        $ledger = WalletService::credit(
            $order->user,
            $amount,
            LedgerReference::CARD_PAYMENT_CREDIT,
            $order->id,
            "{$why} ({$order->reference}, ".$payment->coin().')',
            LedgerAsset::MAIN
        );

        $payment->update(['credited_at' => now(), 'credit_ledger_id' => $ledger->id]);
    }

    // USD value of what was actually sent, scaled from the quoted amount
    protected function receivedUsd(CardPayment $payment): float
    {
        $quoted = (float) $payment->pay_amount;
        $sent = (float) $payment->actually_paid;

        if ($payment->status === 'finished' && ($quoted <= 0 || $sent <= 0)) {
            return (float) $payment->price_amount;
        }

        if ($quoted <= 0) {
            return 0;
        }

        return round((float) $payment->price_amount * $sent / $quoted, 2);
    }

    protected function notify(CardOrder $order, string $title, string $text): void
    {
        try {
            NotificationService::createForUser($order->user, ['title' => $title, 'message' => $text, 'meta' => ['url' => route('cards')]]);
        } catch (\Throwable $e) {
            Log::warning('Card payment notification failed', ['order' => $order->reference, 'error' => $e->getMessage()]);
        }
    }
}
