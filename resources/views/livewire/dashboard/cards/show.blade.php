@php
    use App\Enums\CardOrderStatus;
    $status = $order->status;
    $currentIndex = $status->isUnpaid() ? 0 : array_search($status, $journey, true);
@endphp

<div class="ic-page">
    <a href="{{ route('cards') }}" class="ic-back"><iconify-icon icon="solar:arrow-left-linear"></iconify-icon> All cards</a>

    <section class="ic-detail">
        <div class="ic-detail__card">
            <div class="ic-hero__aurora" aria-hidden="true"></div>
            <x-cards.visual :network="$order->network" :design="$order->design" :name="$order->name_on_card" :last4="$order->last_four" :expiry="$order->expiry" size="lg" flip />

            <div class="ic-detail__headline">
                @if ($order->isFrozen())
                    <span class="ic-status ic-status--warning">Frozen</span>
                @else
                    <span class="ic-status ic-status--{{ $status->color() }}">{{ $status->label() }}</span>
                @endif
                <h1 class="ic-h2">{{ $order->card_name }}</h1>
                <p class="ic-muted ic-mono">{{ $order->reference }}</p>
            </div>

            @if ($order->user_message)
                <div class="ic-banner {{ $status === CardOrderStatus::REJECTED ? 'ic-banner--warn' : 'ic-banner--info' }}">
                    <iconify-icon icon="solar:chat-round-line-bold" class="text-xl"></iconify-icon>
                    <p>{{ $order->user_message }}</p>
                </div>
            @endif

            @if ($status === CardOrderStatus::SHIPPED && $order->tracking_number)
                <div class="ic-track">
                    <div>
                        <small>{{ $order->courier ?: 'Courier' }}</small>
                        <p class="ic-mono">{{ $order->tracking_number }}</p>
                    </div>
                    @if ($order->tracking_url)
                        <a href="{{ $order->tracking_url }}" target="_blank" rel="noopener" class="ic-btn ic-btn--sm">Track parcel</a>
                    @endif
                </div>
            @endif
        </div>

        <div class="ic-detail__side">
            @if ($unpaid)
                @php $polling = $payment && ! $payment->isExpired() && ! $changingCoin; @endphp
                <div class="ic-panel ic-pay" @if ($polling) wire:poll.5s="checkPayment" @endif>
                    @if ($payment && ! $needsCoin)
                        <div class="ic-pay__head"
                             x-data="{ left: {{ (int) max(0, now()->diffInSeconds($payment->expires_at, false)) }}, get label() { const m = Math.floor(this.left / 60), s = this.left % 60; return m + ':' + String(s).padStart(2, '0'); } }"
                             x-init="const t = setInterval(() => { if (left > 0) left--; else { clearInterval(t); $wire.$refresh(); } }, 1000)">
                            <div>
                                <p class="ic-eyebrow">Step 1 of 2 · Payment</p>
                                <h2 class="ic-h4">Complete your payment</h2>
                            </div>
                            @if ($payment->stage() === 1 && ! $payment->isPartial())
                                <span class="ic-timer" :class="left < 120 && 'is-low'"><iconify-icon icon="solar:clock-circle-linear"></iconify-icon><span x-text="label"></span></span>
                            @endif
                        </div>

                        <ol class="ic-paysteps">
                            @foreach (['Send payment', 'Confirming', 'Received'] as $i => $label)
                                <li @class(['is-done' => $payment->stage() > $i + 1, 'is-current' => $payment->stage() === $i + 1])>
                                    <span>
                                        @if ($payment->stage() > $i + 1)
                                            <iconify-icon icon="solar:check-read-linear"></iconify-icon>
                                        @else
                                            {{ $i + 1 }}
                                        @endif
                                    </span>
                                    <b>{{ $label }}</b>
                                </li>
                            @endforeach
                        </ol>

                        @if ($payment->isPartial())
                            <div class="ic-banner ic-banner--warn">
                                <iconify-icon icon="solar:danger-triangle-bold" class="text-xl"></iconify-icon>
                                <p>We received less than required. Send the remaining <strong class="ic-mono">{{ rtrim(rtrim(number_format($payment->remainingCrypto(), 8), '0'), '.') }} {{ $payment->coin() }}</strong> to the same address, or contact support.</p>
                            </div>
                        @elseif ($payment->stage() === 2)
                            <div class="ic-banner ic-banner--info">
                                <span class="ic-spin"></span>
                                <p>Payment detected. Waiting for blockchain confirmations, this usually takes a few minutes. You can leave this page.</p>
                            </div>
                        @endif

                        @if ($payment->stage() === 1 || $payment->isPartial())
                            <div class="ic-pay__amount" x-data="{ copied: false }">
                                <small>Send exactly</small>
                                <button type="button" class="ic-copy ic-pay__big" x-on:click="navigator.clipboard.writeText('{{ rtrim(rtrim(number_format((float) $payment->pay_amount, 8, '.', ''), '0'), '.') }}'); copied = true; setTimeout(() => copied = false, 1500)">
                                    <span class="ic-mono">{{ rtrim(rtrim(number_format((float) $payment->pay_amount, 8, '.', ''), '0'), '.') }}</span>
                                    <b>{{ $payment->coin() }}</b>
                                    <iconify-icon :icon="copied ? 'solar:check-circle-bold' : 'solar:copy-linear'"></iconify-icon>
                                </button>
                                <small>≈ ${{ number_format($payment->price_amount, 2) }} · network fees are on you</small>
                            </div>

                            <div class="ic-pay__wallet">
                                @if ($qr)
                                    <div class="ic-qr"><img src="{{ $qr }}" alt="Payment address QR code"></div>
                                @endif
                                <div class="ic-pay__address" x-data="{ copied: false }">
                                    <small>To this {{ $payment->coin() }} address</small>
                                    <p class="ic-mono">{{ $payment->pay_address }}</p>
                                    <button type="button" class="ic-btn ic-btn--ghost ic-btn--sm" x-on:click="navigator.clipboard.writeText('{{ $payment->pay_address }}'); copied = true; setTimeout(() => copied = false, 1500)">
                                        <iconify-icon :icon="copied ? 'solar:check-circle-bold' : 'solar:copy-linear'"></iconify-icon>
                                        <span x-text="copied ? 'Copied' : 'Copy address'"></span>
                                    </button>
                                    @if ($payment->payin_extra_id)
                                        <small class="ic-warn-text">Memo / tag (required): <span class="ic-mono">{{ $payment->payin_extra_id }}</span></small>
                                    @endif
                                </div>
                            </div>

                            <ul class="ic-pay__tips">
                                <li><iconify-icon icon="solar:info-circle-linear"></iconify-icon>Send only {{ $payment->coin() }}. Other coins or networks will be lost.</li>
                                <li><iconify-icon icon="solar:refresh-linear"></iconify-icon>This page updates by itself. We also notify you when the payment lands.</li>
                            </ul>

                            @if ($payment->stage() === 1 && (float) $payment->actually_paid <= 0)
                                <button type="button" class="ic-link" wire:click="$set('changingCoin', true)"><iconify-icon icon="solar:refresh-circle-linear"></iconify-icon>Pay with a different coin</button>
                            @endif
                        @endif
                    @else
                        <div>
                            @if ($payment && ! $changingCoin)
                                <p class="ic-eyebrow">Payment window closed</p>
                                <h2 class="ic-h4">Start a new payment</h2>
                                <p class="ic-muted">Nothing was received for the last payment. Pick a coin to get a fresh address and amount. If you already sent crypto to the old address, don't worry: it is still tracked and lands in your main balance or completes this order.</p>
                            @else
                                <p class="ic-eyebrow">Payment</p>
                                <h2 class="ic-h4">Choose a coin</h2>
                                <p class="ic-muted">You'll get the exact amount and a wallet address for ${{ number_format($order->fee, 2) }}.</p>
                            @endif
                        </div>

                        @if (empty($coins))
                            <div class="ic-banner ic-banner--warn">
                                <iconify-icon icon="solar:danger-triangle-bold" class="text-xl"></iconify-icon>
                                <p>Crypto payments are unavailable right now. Please try again in a few minutes.</p>
                            </div>
                        @else
                            <div class="ic-coins">
                                @foreach ($coins as $c)
                                    <label @class(['ic-coin', 'is-selected' => $coin === $c['code']])>
                                        <input type="radio" wire:model.live="coin" value="{{ $c['code'] }}" class="sr-only">
                                        <iconify-icon icon="{{ $c['icon'] }}" class="ic-coin__icon"></iconify-icon>
                                        <span class="ic-coin__body">
                                            <strong>{{ $c['symbol'] }}</strong>
                                            <small>{{ $c['network'] ?? $c['name'] }}</small>
                                        </span>
                                        <iconify-icon icon="solar:check-circle-bold" class="ic-coin__tick"></iconify-icon>
                                    </label>
                                @endforeach
                            </div>
                            @error('coin') <em class="ic-error">{{ $message }}</em> @enderror
                            <button type="button" class="ic-btn ic-btn--shine ic-btn--block" wire:click="newPayment" wire:loading.attr="disabled" wire:target="newPayment">
                                <span wire:loading.remove wire:target="newPayment">Get payment address</span>
                                <span wire:loading wire:target="newPayment">Opening payment…</span>
                            </button>
                            @if ($changingCoin)
                                <button type="button" class="ic-btn ic-btn--ghost ic-btn--block" wire:click="$set('changingCoin', false)">Keep current payment</button>
                            @endif
                        @endif
                    @endif

                    <p class="ic-secure"><iconify-icon icon="solar:shield-keyhole-bold"></iconify-icon>Secured by NOWPayments · Order {{ $order->reference }}</p>
                </div>
            @endif

            @if ($active)
                <div class="ic-panel ic-balance">
                    <div class="ic-balance__head">
                        <div>
                            <small>Card balance</small>
                            <p class="ic-balance__amount">${{ number_format($order->balance, 2) }}</p>
                        </div>
                        <iconify-icon icon="solar:wallet-money-bold-duotone" class="ic-balance__icon"></iconify-icon>
                    </div>

                    @if ($order->isFrozen())
                        <div class="ic-banner ic-banner--warn">
                            <iconify-icon icon="solar:lock-keyhole-bold" class="text-xl"></iconify-icon>
                            <p>This card is frozen{{ $order->frozen_reason ? ': '.$order->frozen_reason : '.' }} Contact support to unfreeze it.</p>
                        </div>
                    @else
                        <div x-data="{ tab: 'topup' }" class="ic-balance__body">
                            <div class="ic-seg">
                                <button type="button" :class="tab === 'topup' && 'is-on'" x-on:click="tab = 'topup'">Top up</button>
                                <button type="button" :class="tab === 'withdraw' && 'is-on'" x-on:click="tab = 'withdraw'">Move to wallet</button>
                            </div>

                            <form x-show="tab === 'topup'" wire:submit="topUp" class="ic-form-grid">
                                @if (! $topupEnabled)
                                    <p class="ic-muted">Top-ups are paused at the moment.</p>
                                @else
                                    <label class="ic-field ic-field--full">
                                        <span>Amount <small>min ${{ number_format($topupMin, 2) }}{{ $topupMax > 0 ? ' · max $'.number_format($topupMax, 2) : '' }}</small></span>
                                        <input type="number" step="0.01" min="0" class="ic-input" wire:model.live.debounce.400ms="topupAmount" placeholder="0.00">
                                        @error('topupAmount') <em>{{ $message }}</em> @enderror
                                    </label>

                                    <div class="ic-options ic-field--full">
                                        @foreach ($balances as $key => $wallet)
                                            <label @class(['ic-option', 'is-selected' => $topupFrom === $key])>
                                                <input type="radio" class="sr-only" wire:model.live="topupFrom" value="{{ $key }}">
                                                <span class="ic-option__radio"></span>
                                                <span class="ic-option__body"><strong>{{ $wallet['label'] }}</strong><small>Available</small></span>
                                                <span class="ic-option__amount">${{ number_format($wallet['amount'], 2) }}</span>
                                            </label>
                                        @endforeach
                                    </div>

                                    @if ($feePercent > 0 && is_numeric($topupAmount) && $topupAmount > 0)
                                        <dl class="ic-review ic-field--full">
                                            <div><dt>Fee ({{ rtrim(rtrim(number_format($feePercent, 2), '0'), '.') }}%)</dt><dd>${{ number_format($topupFee, 2) }}</dd></div>
                                            <div class="ic-review__total"><dt>Total from wallet</dt><dd>${{ number_format((float) $topupAmount + $topupFee, 2) }}</dd></div>
                                        </dl>
                                    @endif

                                    <button type="submit" class="ic-btn ic-btn--block ic-field--full" wire:loading.attr="disabled" wire:target="topUp">Top up card</button>
                                @endif
                            </form>

                            <form x-show="tab === 'withdraw'" x-cloak wire:submit="withdraw" class="ic-form-grid">
                                @if (! $withdrawEnabled)
                                    <p class="ic-muted">Moving money off the card is paused at the moment.</p>
                                @else
                                    <label class="ic-field ic-field--full">
                                        <span>Amount <small>goes to your main balance</small></span>
                                        <div class="ic-input-row">
                                            <input type="number" step="0.01" min="0" class="ic-input" wire:model="withdrawAmount" placeholder="0.00">
                                            <button type="button" class="ic-btn ic-btn--ghost ic-btn--sm" wire:click="$set('withdrawAmount', '{{ $order->balance }}')">Max</button>
                                        </div>
                                        @error('withdrawAmount') <em>{{ $message }}</em> @enderror
                                    </label>
                                    <button type="submit" class="ic-btn ic-btn--ghost ic-btn--block ic-field--full" wire:loading.attr="disabled" wire:target="withdraw">Move to wallet</button>
                                @endif
                            </form>
                        </div>
                    @endif
                </div>

                @if ($order->hasNumber())
                <div class="ic-panel">
                    <div class="ic-panel__head">
                        <h2 class="ic-h4">Card details</h2>
                        @if ($revealed)
                            <button type="button" class="ic-btn ic-btn--ghost ic-btn--sm" wire:click="hide">Hide</button>
                        @endif
                    </div>

                    @if ($revealed)
                        <dl class="ic-review">
                            <div><dt>Card number</dt><dd class="ic-mono">{{ $order->formattedNumber() }}</dd></div>
                            <div><dt>Expiry</dt><dd class="ic-mono">{{ $order->expiry }}</dd></div>
                            <div><dt>CVV</dt><dd class="ic-mono">{{ $order->cvv }}</dd></div>
                            <div><dt>Name</dt><dd class="ic-mono">{{ $order->name_on_card }}</dd></div>
                        </dl>
                        <p class="ic-muted ic-small">Never share these details with anyone, including people claiming to be Invora staff.</p>
                    @else
                        <dl class="ic-review">
                            <div><dt>Card number</dt><dd class="ic-mono">{{ $order->maskedNumber() }}</dd></div>
                            <div><dt>Expiry</dt><dd class="ic-mono">{{ $order->expiry }}</dd></div>
                        </dl>
                        <form wire:submit="reveal" class="ic-form-grid">
                            <label class="ic-field ic-field--full">
                                <span>Enter your password to show the full number and CVV</span>
                                <div class="ic-input-row">
                                    <input type="password" class="ic-input" wire:model="password" autocomplete="current-password">
                                    <button type="submit" class="ic-btn ic-btn--sm">Show</button>
                                </div>
                                @error('password') <em>{{ $message }}</em> @enderror
                            </label>
                        </form>
                    @endif
                </div>
                @endif

                <div class="ic-panel">
                    <h2 class="ic-h4">Card history</h2>
                    @if ($transactions->isEmpty())
                        <p class="ic-muted">No transactions yet. Top up to get started.</p>
                    @else
                        <ul class="ic-txns">
                            @foreach ($transactions as $txn)
                                <li>
                                    <span @class(['ic-txns__icon', 'is-in' => $txn->isIncoming()])>
                                        <iconify-icon icon="{{ $txn->isIncoming() ? 'solar:arrow-left-down-linear' : 'solar:arrow-right-up-linear' }}"></iconify-icon>
                                    </span>
                                    <div class="ic-txns__body">
                                        <p>{{ $txn->description ?: $txn->typeLabel() }}</p>
                                        <small>{{ $txn->created_at->format('d M Y, H:i') }}{{ $txn->fee > 0 ? ' · fee $'.number_format($txn->fee, 2) : '' }}</small>
                                    </div>
                                    <div class="ic-txns__amount">
                                        <p @class(['ic-good' => $txn->isIncoming()])>{{ $txn->isIncoming() ? '+' : '-' }}${{ number_format($txn->amount, 2) }}</p>
                                        <small>${{ number_format($txn->balance_after, 2) }}</small>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if ($transactions->hasPages())
                            <div class="ic-pager">
                                <button type="button" class="ic-btn ic-btn--ghost ic-btn--sm" wire:click="previousPage" @disabled($transactions->onFirstPage())>Newer</button>
                                <small class="ic-muted">Page {{ $transactions->currentPage() }} of {{ $transactions->lastPage() }}</small>
                                <button type="button" class="ic-btn ic-btn--ghost ic-btn--sm" wire:click="nextPage" @disabled(! $transactions->hasMorePages())>Older</button>
                            </div>
                        @endif
                    @endif
                </div>
            @endif

            <div class="ic-panel">
                <h2 class="ic-h4">Progress</h2>
                <ol class="ic-timeline">
                    @foreach ($journey as $i => $step)
                        @php
                            $done = $currentIndex !== false && $i <= $currentIndex;
                            $time = $order->stepTime($step);
                            $stepLabel = match ($step) {
                                CardOrderStatus::AWAITING_PAYMENT => 'Pre-order placed',
                                CardOrderStatus::PENDING => 'Paid · under review',
                                default => $step->label(),
                            };
                        @endphp
                        <li @class(['is-done' => $done, 'is-current' => $i === $currentIndex, 'is-bad' => $step->isClosed()])>
                            <span class="ic-timeline__dot"></span>
                            <div>
                                <p>{{ $stepLabel }}</p>
                                <small>{{ $done && $time ? $time->format('d M Y, H:i') : 'Waiting' }}</small>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>

            <div class="ic-panel">
                <h2 class="ic-h4">Order details</h2>
                <dl class="ic-review">
                    <div><dt>Type</dt><dd>{{ $order->form->label() }}</dd></div>
                    <div><dt>Card limit</dt><dd>{{ $order->limitLabel() }}</dd></div>
                    <div><dt>Name on card</dt><dd class="ic-mono">{{ $order->name_on_card }}</dd></div>
                    @if ($order->isPhysical())
                        <div><dt>Deliver to</dt><dd>{{ $order->shippingAddress() }}</dd></div>
                    @endif
                    <div><dt>Payment</dt><dd>{{ $order->isPaid() ? $order->paidFromLabel().' · '.$order->paid_at->format('d M Y, H:i') : 'Not paid yet' }}</dd></div>
                    <div class="ic-review__total"><dt>Pre-order fee</dt><dd>${{ number_format($order->fee, 2) }}</dd></div>
                    @if ($order->refunded_at)
                        <div><dt>Refunded</dt><dd class="ic-good">${{ number_format($order->fee, 2) }} to {{ strtolower($order->refundAsset()->label()) }} · {{ $order->refunded_at->format('d M Y') }}</dd></div>
                    @endif
                </dl>
            </div>

            @if ($canCancel)
                <div class="ic-panel ic-panel--quiet" x-data="{ confirm: false }">
                    <p class="ic-muted">
                        @if ($unpaid)
                            Not going ahead? Cancel this pre-order. If any crypto already reached us, it is added to your main balance.
                        @else
                            Changed your mind? You can cancel while your pre-order is {{ strtolower($status->label()) }} and get the full fee back to your main balance.
                        @endif
                    </p>
                    <button type="button" class="ic-btn ic-btn--danger ic-btn--block" x-show="!confirm" x-on:click="confirm = true">Cancel pre-order</button>
                    <div x-show="confirm" x-cloak class="ic-confirm">
                        <p>{{ $unpaid ? 'Cancel this pre-order?' : 'Cancel and refund $'.number_format($order->fee, 2).'?' }}</p>
                        <div>
                            <button type="button" class="ic-btn ic-btn--ghost" x-on:click="confirm = false">Keep it</button>
                            <button type="button" class="ic-btn ic-btn--danger" wire:click="cancel" wire:loading.attr="disabled">Yes, cancel</button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </section>
</div>
