@php
    use App\Enums\CardOrderStatus;
    $status = $order->status;
    $currentIndex = array_search($status, $journey, true);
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
                        @endphp
                        <li @class(['is-done' => $done, 'is-current' => $i === $currentIndex, 'is-bad' => $step->isClosed()])>
                            <span class="ic-timeline__dot"></span>
                            <div>
                                <p>{{ $step === CardOrderStatus::PENDING ? 'Pre-order placed' : $step->label() }}</p>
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
                    <div><dt>Paid from</dt><dd>{{ \App\Enums\LedgerAsset::from($order->paid_from)->label() }}</dd></div>
                    <div class="ic-review__total"><dt>Pre-order fee</dt><dd>${{ number_format($order->fee, 2) }}</dd></div>
                    @if ($order->refunded_at)
                        <div><dt>Refunded</dt><dd class="ic-good">${{ number_format($order->fee, 2) }} · {{ $order->refunded_at->format('d M Y') }}</dd></div>
                    @endif
                </dl>
            </div>

            @if ($canCancel)
                <div class="ic-panel ic-panel--quiet" x-data="{ confirm: false }">
                    <p class="ic-muted">Changed your mind? You can cancel while your pre-order is {{ strtolower($status->label()) }} and get the full fee back.</p>
                    <button type="button" class="ic-btn ic-btn--danger ic-btn--block" x-show="!confirm" x-on:click="confirm = true">Cancel pre-order</button>
                    <div x-show="confirm" x-cloak class="ic-confirm">
                        <p>Cancel and refund ${{ number_format($order->fee, 2) }}?</p>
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
