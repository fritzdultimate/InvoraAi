<?php

namespace App\Services\Card;

use App\Enums\CardForm;
use App\Enums\CardOrderStatus;
use App\Enums\LedgerAsset;
use App\Enums\LedgerReference;
use App\Mail\AdminAlertMail;
use App\Mail\CardOrderUpdateMail;
use App\Models\BotLicense;
use App\Models\CardOrder;
use App\Models\CardProduct;
use App\Models\User;
use App\Services\AdminNotifier;
use App\Services\NotificationService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CardOrderService
{
    // Why this user can't order this card right now, or null if they can.
    public function blockReason(User $user, ?CardProduct $product = null): ?string
    {
        if (! CardProgram::isEnabled() || ! CardProgram::isOpen()) {
            return 'Card pre-orders are closed at the moment.';
        }

        if (CardProgram::requiresKyc() && $user->kyc_status !== 'approved') {
            return 'Complete identity verification (KYC) to pre-order a card.';
        }

        if (CardProgram::requiresActiveLicense() && ! $this->hasActiveLicense($user)) {
            return 'An active bot license is required to pre-order a card.';
        }

        if (! $product) {
            return null;
        }

        if (! $product->is_active) {
            return 'This card is not available.';
        }

        if ($product->slotsLeft() === 0) {
            return 'This card is sold out.';
        }

        $held = CardOrder::where('user_id', $user->id)
            ->where('card_product_id', $product->id)
            ->whereNotIn('status', CardOrderStatus::released())
            ->count();

        if ($held >= $product->max_per_user) {
            return 'You already have the maximum number of this card.';
        }

        return null;
    }

    /**
     * Creates the order and opens a crypto payment for the fee.
     * The order waits in "awaiting payment" until NOWPayments confirms it.
     *
     * $details: name_on_card, form (needed when the card is offered as both),
     * and for physical cards the phone and address fields.
     */
    public function placeOrder(User $user, CardProduct $product, string $coin, array $details): CardOrder
    {
        $payments = app(CardPaymentService::class);

        return DB::transaction(function () use ($user, $product, $coin, $details, $payments) {
            // lock the user and the product so two requests can't both pass the checks
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $product = CardProduct::whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->blockReason($user, $product)) {
                throw new CardOrderException($reason);
            }

            $form = CardForm::tryFrom($details['form'] ?? '') ?? $product->forms()[0];

            if (! $product->offers($form)) {
                throw new CardOrderException("This card is not available as a {$form->label()}.");
            }

            if ($form === CardForm::PHYSICAL && empty($details['address_line1'])) {
                throw new CardOrderException('A delivery address is needed for a physical card.');
            }

            if (! in_array(strtolower($coin), $payments->coinCodes(), true)) {
                throw new CardOrderException('Choose a coin to pay with.');
            }

            $order = CardOrder::create([
                'reference' => CardOrder::newReference(),
                'user_id' => $user->id,
                'card_product_id' => $product->id,
                'card_name' => $product->name,
                'network' => $product->network,
                'form' => $form,
                'design' => $product->design,
                'fee' => $product->preorder_fee,
                'spending_limit' => $product->spending_limit,
                'limit_period' => $product->limit_period,
                'paid_from' => 'crypto',
                'status' => CardOrderStatus::AWAITING_PAYMENT,
                'name_on_card' => strtoupper(trim($details['name_on_card'])),
                ...($form === CardForm::PHYSICAL ? [
                    'phone' => $details['phone'] ?? null,
                    'address_line1' => $details['address_line1'] ?? null,
                    'address_line2' => $details['address_line2'] ?? null,
                    'city' => $details['city'] ?? null,
                    'state' => $details['state'] ?? null,
                    'postal_code' => $details['postal_code'] ?? null,
                    'country' => $details['country'] ?? null,
                ] : []),
            ]);

            // a failed payment request throws and rolls the order back
            $payments->start($order, $coin);

            return $order->fresh();
        });
    }

    // the customer's unpaid order for this card, if any (so we send them back to it instead of making another)
    public function unpaidOrderFor(User $user, CardProduct $product): ?CardOrder
    {
        return CardOrder::where('user_id', $user->id)
            ->where('card_product_id', $product->id)
            ->where('status', CardOrderStatus::AWAITING_PAYMENT->value)
            ->latest('id')
            ->first();
    }

    // new payment for an unpaid order: after it expired, or to switch coin
    public function retryPayment(CardOrder $order, User $user, string $coin): CardOrder
    {
        $payments = app(CardPaymentService::class);

        return DB::transaction(function () use ($order, $user, $coin, $payments) {
            $order = CardOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->user_id !== $user->id || $order->isPaid() || ! $order->status->isUnpaid()) {
                throw new CardOrderException('This order does not need a payment.');
            }

            $current = $order->latestPayment;

            if ($current && ! $current->isExpired() && ($current->stage() > 1 || (float) $current->actually_paid > 0)) {
                throw new CardOrderException('A payment is already on its way. Please wait for it to confirm.');
            }

            if (! CardProgram::isEnabled() || ! CardProgram::isOpen()) {
                throw new CardOrderException('Card pre-orders are closed at the moment.');
            }

            if ($order->status === CardOrderStatus::PAYMENT_EXPIRED && $order->product?->slotsLeft() === 0) {
                throw new CardOrderException('This card sold out while your payment was open.');
            }

            if (! in_array(strtolower($coin), $payments->coinCodes(), true)) {
                throw new CardOrderException('Choose a coin to pay with.');
            }

            $payments->start($order, $coin);

            return $order->fresh();
        });
    }

    public function canUserCancel(CardOrder $order): bool
    {
        if ($order->status->isUnpaid()) {
            return true;
        }

        return match (CardProgram::cancelUntil()) {
            'pending' => $order->status === CardOrderStatus::PENDING,
            'approved' => in_array($order->status, [CardOrderStatus::PENDING, CardOrderStatus::APPROVED]),
            default => false,
        };
    }

    public function cancelByUser(CardOrder $order, User $user): CardOrder
    {
        if ($order->user_id !== $user->id || ! $this->canUserCancel($order)) {
            throw new CardOrderException('This pre-order can no longer be cancelled.');
        }

        return $this->closeAndRefund($order, CardOrderStatus::CANCELLED, 'Cancelled by you.');
    }

    public function reject(CardOrder $order, string $reason): CardOrder
    {
        if (! $order->status->isOpen()) {
            throw new CardOrderException('Only open pre-orders can be rejected.');
        }

        return $this->closeAndRefund($order, CardOrderStatus::REJECTED, $reason);
    }

    /**
     * Moves an order one step forward: approved, processing, shipped or active.
     * $data carries courier/tracking for shipped. The card number is generated on approval.
     */
    public function advance(CardOrder $order, CardOrderStatus $to, array $data = []): CardOrder
    {
        $order = DB::transaction(function () use ($order, $to, $data) {
            $order = CardOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($this->nextStatus($order) !== $to) {
                throw new CardOrderException("This order can't move to {$to->label()} from {$order->status->label()}.");
            }

            $changes = ['status' => $to];

            match ($to) {
                CardOrderStatus::APPROVED => $changes['approved_at'] = now(),
                CardOrderStatus::PROCESSING => $changes['processing_at'] = now(),
                CardOrderStatus::SHIPPED => $changes += [
                    'shipped_at' => now(),
                    'courier' => $data['courier'] ?? null,
                    'tracking_number' => $data['tracking_number'] ?? null,
                    'tracking_url' => $data['tracking_url'] ?? null,
                ],
                CardOrderStatus::ACTIVE => $changes['activated_at'] = now(),
                default => null,
            };

            if (! empty($data['user_message'])) {
                $changes['user_message'] = $data['user_message'];
            }

            $order->update($changes);

            // the card number is issued on approval (or on activation for orders approved before numbers existed)
            if (in_array($to, [CardOrderStatus::APPROVED, CardOrderStatus::ACTIVE])) {
                app(CardNumberService::class)->assign($order);
            }

            return $order;
        });

        [$title, $text] = match ($to) {
            CardOrderStatus::APPROVED => ['Pre-order approved', "Your {$order->card_name} pre-order has been approved and is queued for production."],
            CardOrderStatus::PROCESSING => ['Your card is in production', "Your {$order->card_name} is being produced."],
            CardOrderStatus::SHIPPED => ['Your card is on its way', "Your {$order->card_name} has been shipped".($order->courier ? " with {$order->courier}" : '').'.'],
            CardOrderStatus::ACTIVE => ['Your card is active', "Your {$order->card_name} ending in {$order->last_four} is now active."],
            default => [null, null],
        };

        if ($title) {
            $this->tellUser($order, $title, $text);
        }

        return $order;
    }

    // the status an admin can move this order to next, or null at the end
    public function nextStatus(CardOrder $order): ?CardOrderStatus
    {
        $journey = CardOrderStatus::journey($order->form);
        $position = array_search($order->status, $journey, true);

        return $position === false ? null : ($journey[$position + 1] ?? null);
    }

    /**
     * Admin delete (moves the card to the trash, can be restored).
     * Optionally returns the card balance and the pre-order fee to the customer first.
     */
    public function delete(CardOrder $order, bool $returnBalance, bool $refundFee, ?string $message = null): void
    {
        DB::transaction(function () use ($order, $returnBalance, $refundFee) {
            $order = CardOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($returnBalance && (float) $order->balance > 0) {
                app(CardWalletService::class)->returnBalance($order, "Card {$order->reference} closed, balance returned");
            }

            if (! $order->isPaid()) {
                app(CardPaymentService::class)->creditPartials($order);
            }

            if ($refundFee && $order->isPaid() && ! $order->refunded_at && $order->status !== CardOrderStatus::ACTIVE) {
                $ledger = WalletService::credit(
                    $order->user,
                    (float) $order->fee,
                    LedgerReference::CARD_PREORDER_REFUND,
                    $order->id,
                    "Card pre-order refund {$order->reference}",
                    $order->refundAsset()
                );

                $order->update(['refunded_at' => now(), 'refund_ledger_id' => $ledger->id]);
            }

            $order->delete();
        });

        if ($message) {
            try {
                NotificationService::createForUser($order->user, [
                    'title' => 'Card removed',
                    'message' => $message,
                    'meta' => ['url' => route('cards')],
                ]);
            } catch (\Throwable $e) {
                Log::warning('Card removed notification failed', ['order' => $order->reference, 'error' => $e->getMessage()]);
            }
        }
    }

    public function restore(CardOrder $order): void
    {
        $order->restore();
    }

    // gone for good, along with its card history; wallet ledger entries stay
    public function forceDelete(CardOrder $order): void
    {
        $order->forceDelete();
    }

    // closes an open order; the fee goes back only if it was paid, part payments always go back
    protected function closeAndRefund(CardOrder $order, CardOrderStatus $status, string $message): CardOrder
    {
        $returned = 0;

        $order = DB::transaction(function () use ($order, $status, $message, &$returned) {
            $order = CardOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $order->status->isOpen() || $order->refunded_at) {
                throw new CardOrderException('This pre-order is already closed.');
            }

            $changes = [
                'status' => $status,
                $status === CardOrderStatus::CANCELLED ? 'cancelled_at' : 'rejected_at' => now(),
                'user_message' => $message,
            ];

            if ($order->isPaid()) {
                $ledger = WalletService::credit(
                    $order->user,
                    (float) $order->fee,
                    LedgerReference::CARD_PREORDER_REFUND,
                    $order->id,
                    "Card pre-order refund {$order->reference}",
                    $order->refundAsset()
                );

                $changes += ['refunded_at' => now(), 'refund_ledger_id' => $ledger->id];
                $returned = (float) $order->fee;
            } else {
                $returned = app(CardPaymentService::class)->creditPartials($order);
            }

            $order->update($changes);

            return $order;
        });

        $money = $returned > 0
            ? ' $'.number_format($returned, 2).' has been returned to your '.strtolower($order->refundAsset()->label()).'.'
            : '';

        $this->tellUser(
            $order,
            $status === CardOrderStatus::CANCELLED ? 'Pre-order cancelled' : 'Pre-order not approved',
            $message.$money
        );

        return $order;
    }

    protected function hasActiveLicense(User $user): bool
    {
        return BotLicense::where('user_id', $user->id)->where('expires_at', '>', now())->exists();
    }

    // in-app notification plus email; runs after the money has moved, so it must never throw
    public function tellUser(CardOrder $order, string $title, string $text): void
    {
        try {
            NotificationService::createForUser($order->user, [
                'title' => $title,
                'message' => $text,
                'meta' => ['url' => route('cards.order', $order)],
            ]);

            Mail::to($order->user)->send(new CardOrderUpdateMail($order, $title, $text));
        } catch (\Throwable $e) {
            Log::warning('Card order email failed', ['order' => $order->reference, 'error' => $e->getMessage()]);
        }
    }

    // the order is already paid at this point, so a failed alert is logged, never thrown
    public function tellAdmins(CardOrder $order): void
    {
        try {
            $this->sendAdminAlert($order);
        } catch (\Throwable $e) {
            Log::warning('Card order admin alert failed', ['order' => $order->reference, 'error' => $e->getMessage()]);
        }
    }

    protected function sendAdminAlert(CardOrder $order): void
    {
        AdminNotifier::notify(new AdminAlertMail(
            subjectLine: "New card pre-order {$order->reference}",
            badge: 'CARD PRE-ORDER',
            badgeColor: 'info',
            heading: "{$order->user->name} pre-ordered a {$order->card_name}",
            intro: 'The fee has been paid. Review the order in the admin panel.',
            rows: [
                'Reference' => $order->reference,
                'Card' => "{$order->card_name} ({$order->network->label()}, {$order->form->label()})",
                'Fee' => '$'.number_format($order->fee, 2),
                'Paid with' => $order->paidFromLabel(),
                'Customer' => "{$order->user->name} ({$order->user->email})",
            ],
            url: url('/admin/card-orders/'.$order->id),
            ctaLabel: 'Review order',
        ));
    }
}
