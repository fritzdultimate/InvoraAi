<div class="invora-container">

    <div class="invora-deposit-page">

        <!-- HERO BALANCE -->

        <div class="invora-balance-card">

            <div class="invora-balance-top">
                <div>
                    <div class="invora-balance-title">Deposit Balance</div>

                    <div class="invora-balance-amount">
                        ${{ number_format(auth()->user()->deposit_balance + auth()->user()->deposit_bonus_balance, 2) }}
                    </div>

                    <!-- PROFIT -->
                    <div class="invora-balance-profit">
                        +${{ number_format(auth()->user()->deposit_bonus_balance, 2) }} bonus
                    </div>

                    <div class="invora-balance-meta">
                        Funds ready for investment
                    </div>
                </div>
            </div>

        </div>

        <div class="invora-withdrawal-notice">
            <h4>Deposit Notice</h4>

            <ul>
                <li>Minimum deposit: <strong>$50</strong></li>
                <li>Ensure you send only the selected <strong>currency & network</strong></li>
                <li>Deposits are credited after <strong>network confirmation</strong></li>
                <li>Sending from unsupported networks may result in <strong>loss of funds</strong></li>
                <li>Send the <strong>exact amount</strong> to avoid delays</li>
                <li>Do not send multiple transactions to the same address unless instructed</li>
                <li>Only send <strong>{{ $selectedWallet['label'] ?? 'the selected asset' }}</strong> to this address</li>
            </ul>

            <div class="invora-warning">
                ⚠️ Incorrect network or token transfers cannot be recovered.
            </div>
        </div>


        <!-- DEPOSIT FORM -->
        <div class="invora-carda invora-deposit-card">

            <div class="invora-card-header">
                <h3>Fund Account</h3>
                <span style="font-size: 13px; color: var(--secondary)" class="text-gray-600 text-secondary">Secure crypto funding</span>
            </div>

            <form wire:submit.prevent="prepareDeposit" class="invora-form-pro mt-4">

                <!-- WALLET -->
                <div class="invora-field">
                    <label>Currency</label>

                    <a 
                        class="invora-select-box" 
                        data-modal-toggle="default-modal" 
                        data-modal-target="default-modal" 
                        
                        data-modal-target="default-modal" 
                        data-modal-toggle="default-modal" 
                        href="javascript:void(0)"
                    >
                        @if ($selectedWallet)
                            <div class="invora-select-content">
                                <img src="{{ asset('assets/images/currency/' . strtolower($selectedWallet['currency']) . '.png') }}">
                                <span>{{ $selectedWallet['label'] }}</span>
                            </div>
                        @else
                            <span class="invora-placeholder">Select wallet</span>
                        @endif

                        <i class="ri-arrow-down-s-line"></i>
                    </a>

                    @error('selectedWallet')
                        <span class="invora-error">{{ $message }}</span>
                    @enderror
                </div>

                <!-- NETWORK -->
                @if(!empty($selectedWallet) && $selectedWallet['networks'] && $selectedWallet['networks'][0]['network'])
                <div class="invora-field">
                    <label>Network</label>

                    <div class="invora-select-wrapper">
                        <select wire:model="network">
                            @foreach($selectedWallet['networks'] as $sw)
                                <option value="{{ $sw['raw'] }}">{{ $sw['network'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                @endif

                <!-- AMOUNT -->
                <div class="invora-field">
                    <label>Amount</label>

                    <div class="invora-input-pro">
                        <span class="prefix">$</span>
                        <input 
                            wire:model.defer="amount" 
                            type="text" 
                            placeholder="0.00"
                            inputmode="decimal"
                            id="amountInput"
                            class="deposit-amount"
                        >
                    </div>

                    <div class="invora-hint">
                        Minimum deposit: $50
                    </div>

                    @php
                        $match = \App\Services\Bonus\MatchingBonus::settings();
                        $showMatch = $match['show_on_deposit']
                            && \App\Services\Bonus\MatchingBonus::status($match) === 'live'
                            && \App\Services\Bonus\MatchingBonus::eligible(auth()->user(), $match);
                    @endphp
                    @if ($showMatch)
                        <div class="mdo"
                             x-data="{
                                amount: 0,
                                tiers: @js(collect($match['tiers'])->sortBy('above')->values()),
                                min: {{ (float) $match['min_deposit'] }},
                                cap: {{ (float) $match['max_bonus'] }},
                                get pct() { let p = 0; this.tiers.forEach(t => { if (this.amount > +t.above) p = +t.percent; }); return this.amount >= this.min ? p : 0; },
                                get bonus() { const b = this.amount * this.pct / 100; return this.cap > 0 ? Math.min(b, this.cap) : b; },
                                money(v) { return '$' + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                             }"
                             x-on:input.document="if ($event.target.id === 'amountInput') amount = parseFloat($event.target.value.replace(/,/g, '')) || 0">
                            <span class="mdo-icon"><i class="ri-gift-2-fill"></i></span>
                            <div class="mdo-body">
                                <strong>{{ $match['campaign_name'] ?: 'Matching deposit bonus' }} · up to {{ \App\Services\Bonus\MatchingBonus::pct(\App\Services\Bonus\MatchingBonus::maxPercent($match)) }}</strong>
                                <span x-show="amount > 0 && pct > 0">You get <b x-text="pct + '%'"></b> matched: <b class="mdo-money" x-text="'+' + money(bonus)"></b> to your deposit bonus balance.</span>
                                <span x-show="amount > 0 && pct === 0" x-cloak>{{ $match['min_deposit'] > 0 ? 'Deposit at least $' . number_format($match['min_deposit']) . ' to get the matching bonus.' : 'Increase the amount to get the matching bonus.' }}</span>
                                <span x-show="amount <= 0">{{ \App\Services\Bonus\MatchingBonus::descriptionText($match) }}</span>
                            </div>
                        </div>

                        <style>
                            .mdo { display: flex; gap: 12px; align-items: flex-start; margin-top: 12px; padding: 12px 14px; border-radius: 12px;
                                background: linear-gradient(135deg, rgba(34, 197, 94, .1), rgba(0, 154, 118, .04)); border: 1px solid rgba(34, 197, 94, .3); }
                            .mdo-icon { display: grid; place-items: center; flex-shrink: 0; width: 34px; height: 34px; border-radius: 10px;
                                color: #04120c; background: linear-gradient(135deg, #22c55e, #009A76); font-size: 17px; }
                            .mdo-body { display: grid; gap: 3px; font-size: 13px; line-height: 1.5; color: #a7b6c6; }
                            .mdo-body strong { color: #e6edf3; font-size: 13.5px; }
                            .mdo-body b { color: #e6edf3; }
                            .mdo-money { color: #4ade80 !important; font-variant-numeric: tabular-nums; }
                        </style>
                    @endif

                    @error('amount')
                        <span class="invora-error">{{ $message }}</span>
                    @enderror
                </div>

                <!-- NOTE -->
                <div class="invora-field">
                    <label>Note</label>

                    <div class="invora-textarea-pro">
                        <textarea wire:model="narration" placeholder="Optional note..."></textarea>
                    </div>
                </div>

                <div class="flex justify-center">
                    @error('general')
                        <span class="invora-error">{{ $message }}</span>
                    @enderror
                </div>

                <!-- BUTTON -->
                <button class="invora-btn-pro">

                    <span wire:loading.remove wire:target="prepareDeposit">
                        Generate Invoice →
                    </span>

                    <span wire:loading wire:target="prepareDeposit">
                        Processing...
                    </span>

                </button>

            </form>

        </div>

        <x-action-message 
            :showConfirm="$showConfirm" 
            :type="$type" 
            :title="$title" 
            :message="$text" 
            :warning="$warning" 
        />


        <!-- HISTORY -->
        <div class="invora-carda mt-4 hidden">

            <div class="invora-card-header">
                <h3>Recent Deposits</h3>
            </div>

            <div class="invora-history">

                @forelse($deposits as $deposit)
                    <div class="invora-history-item">

                        <div>
                            <div class="invora-ref">
                                #{{ $deposit->reference }}
                            </div>

                            <div class="invora-meta">
                                {{ $deposit->created_at->format('M d, Y • h:i A') }}
                            </div>
                        </div>

                        <div class="invora-history-right">

                            <div class="invora-amount">
                                ${{ number_format($deposit->amount, 2) }}
                            </div>

                            <div class="invora-status invora-status-{{ strtolower($deposit->status->value) }}">
                                {{ $deposit->status->value }}
                            </div>

                        </div>

                    </div>
                @empty
                    <div class="invora-empty">
                        No deposits yet
                    </div>
                @endforelse

            </div>

        </div>

    </div>

    <x-dashboard.transaction-history :type="'deposit'" :transactions="$deposits" />

    <!-- Modal Select Currecny Start --> 
    <div 
        id="default-modal" 
        tabindex="-1" 
        aria-hidden="true" 
        class="hidden overflow-y-auto overflow-x-hidden fixed top-0 right-0 left-0 z-50 justify-center items-center w-full md:inset-0 h-[calc(100%-1rem)] max-h-full"
    > 
        <div class="relative p-4 w-full max-w-2xl max-h-full"> 
            <!-- Modal content --> 
            <div class="relative bg-white rounded-lg shadow dark:bg-gray-700"> 
                <!-- Modal header --> 
                <div class="flex items-center justify-between px-6 py-3 border-b rounded-t dark:border-gray-600"> 
                    <h5 class="modal-title text-xl" id="exampleModalEditLabel">Select Wallet</h5> 
                    <button 
                        type="button" 
                        class="text-gray-400 bg-transparent hover:bg-gray-200 hover:text-gray-900 rounded-lg text-sm w-8 h-8 ms-auto inline-flex justify-center items-center dark:hover:bg-gray-600 dark:hover:text-white"
                        data-modal-hide="default-modal"
                    > 
                        <svg class="w-3 h-3" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 14 14"> 
                            <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 6 6m0 0 6 6M7 7l6-6M7 7l-6 6" /> 
                        </svg> 
                        
                        <span class="sr-only">Close modal</span> 
                    </button> 
                </div> 
                
                <!-- Modal body --> 
                <div class="flex flex-col gap-2 p-6"> 
                    @forelse ($nowPaymentWallets as $np) 
                        <a 
                            href="javascript:void(0)" 
                            wire:click="selectWallet(@js($np))" 
                            data-modal-hide="default-modal" 
                            class="flex items-center justify-between gap-2 p-4 border border-neutral-200 dark:border-neutral-600 rounded-lg hover:bg-neutral-50 dark:hover:bg-neutral-600"
                        > 
                            <span class="flex items-center gap-4"> 
                                <img src="{{ asset('assets/images/currency/' . strtolower($np['currency']) . '.png') }}" alt="" class="shrink-0 me-3 overflow-hidden"> 
                                <span class="text-base mb-0 font-medium text-neutral-600 dark:text-neutral-200 block"> 
                                    {{ $np['label'] }} 
                                </span> 
                            </span> 
                            
                            <span class="text-secondary-light text-base">
                                <i class="ri-arrow-right-s-line"></i>
                            </span> 
                        </a> 
                    @empty 
                        <p>No wallet available now.</p> 
                    @endforelse 
                </div> 
            </div> 
        </div> 
    </div> <!-- Modal Select Currecny End -->
</div>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {

            const input = document.getElementById('amountInput');
            if (!input) return;

            input.addEventListener('input', function () {

                let cursor = this.selectionStart; // save cursor position
                let originalLength = this.value.length;

                console.log(this.value.replace(/,/g, ''));
                const v = this.value.replace(/,/g, '');
                // CLEAN INPUT
                let raw = v.replace(/[^0-9.]/g, '');

                // Prevent multiple dots
                let parts = raw.split('.');
                if (parts.length > 2) {
                    raw = parts[0] + '.' + parts.slice(1).join('');
                }

                let [int, dec] = raw.split('.');

                // FORMAT INTEGER
                if (int) {
                    int = int.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                }

                // LIMIT DECIMALS
                if (dec !== undefined) {
                    dec = dec.substring(0, 2);
                    this.value = int + '.' + dec;
                } else {
                    this.value = int;
                }

                // 🔥 FIX CURSOR POSITION
                let newLength = this.value.length;
                cursor = cursor + (newLength - originalLength);
                this.setSelectionRange(cursor, cursor);

                // SEND CLEAN VALUE TO LIVEWIRE
                // @this.set('amount', raw);
            });

        });
    </script>    
@endpush
