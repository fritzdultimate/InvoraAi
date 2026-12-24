<div>

    <div class="invora-invest-page">

        @if (session()->has('success'))
            <div class="invora-toast success" id="invoraToast">
                <div class="toast-icon">✓</div>
                <div class="toast-content">
                    <div class="toast-title">Success</div>
                    <div class="toast-message">
                        {{ session('success') }}
                    </div>
                </div>
            </div>
        @endif  

        <div class="invora-hero-card">

            <div class="invora-hero-left">
                <div class="invora-hero-title">
                    {{ $investment->bot->name }}
                </div>

                <div class="invora-hero-sub">
                    Investment #{{ $investment->id }}
                    @if($investment->moved_at)
                        · moved from {{ $investment->movedFromBot?->name ?? 'previous bot' }} on {{ $investment->moved_at->format('M d, Y') }}
                    @endif
                </div>

                @if($investment->roi_promo_id)
                    <div class="roi-boost-badge {{ $investment->isRoiBoosted() ? '' : 'is-done' }}">
                        <i class="ri-flashlight-fill"></i>
                        {{ rtrim(rtrim(number_format((float) $investment->roi_multiplier, 2), '0'), '.') }}× ROI boost
                        @if($investment->isRoiBoosted())
                            · {{ $investment->roi_boost_ends_at ? 'until ' . $investment->roi_boost_ends_at->format('M d') : 'to maturity' }}
                        @else
                            · ended
                        @endif
                        @if($investment->roi_boost_earned > 0)
                            <span>+${{ number_format($investment->roi_boost_earned, 2) }}</span>
                        @endif
                    </div>
                    <style>
                        .roi-boost-badge {
                            display: inline-flex; align-items: center; gap: 6px; margin-top: 8px;
                            padding: 5px 10px; border-radius: 999px; font-size: 11.5px; font-weight: 600;
                            color: #22c55e; background: rgba(34,197,94,0.1); border: 1px solid rgba(34,197,94,0.28);
                        }
                        .roi-boost-badge.is-done { color: #94a3b8; background: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.08); }
                        .roi-boost-badge span { color: #e2e8f0; font-variant-numeric: tabular-nums; }
                    </style>
                @endif
            </div>

            <div class="invora-hero-right">
                <div class="invora-status-dot {{ $investment->status->value === 'termination_requested' ? 'active' : $investment->status->value }}"></div>
                <span class="invora-status-text">
                    {{
                        match($investment->status->value) {
                            'termination_requested' => 'Active',
                            'terminated' => 'Terminated',
                            'completed' => 'Completed',
                            'active' => 'Active',
                            default => ucfirst($investment->status->value),
                        }
                    }}
                </span>
            </div>

            <div class="invora-hero-balance">
                <h1>
                    ${{ number_format($investment->amount + $investment->total_profit, 2) }}
                </h1>

                <div class="invora-balance-profit">
                    +${{ number_format($investment->total_profit, 2) }}
                </div>
            </div>

            <div class="invora-hero-meta">
                <div>
                    Next payout
                    <strong>{{ now()->diffForHumans($investment->next_cycle_at, true) }}</strong>
                </div>

                <div>
                    ROI
                    <strong>
                        {{ number_format(($investment->total_profit / max($investment->amount,1)) * 100, 2) }}%
                    </strong>
                </div>
            </div>

        </div>

        <!-- TOP CARDS -->
        <div class="invora-invest-top-grid">

            <div class="invora-stat-card">
                <span>Capital</span>
                <h3>${{ number_format($investment->amount, 2) }}</h3>
            </div>

            <div class="invora-stat-card">
                <span>Total Profit</span>
                <h3 class="invora-credit">
                    ${{ number_format($investment->total_profit, 2) }}
                </h3>
            </div>

            <div class="invora-stat-card">
                <span>Status</span>
                <h3 class="{{ $investment->status->value == 'termination_requested' ? 'active' : $investment->status->value }} capitalize">
                    {{
                        match($investment->status->value) {
                            'termination_requested' => 'Active',
                            'terminated' => 'Terminated',
                            'completed' => 'Completed',
                            'active' => 'Active',
                            default => ucfirst($investment->status->value),
                        }
                    }}
                </h3>
            </div>

            <div class="invora-stat-card">
                <span>Full Deposit Released</span>
                <h3 style="font-size: 15px;">
                    {{ $investment->matures_at->format('M d, Y') }}
                </h3>
                <small style="color: #94a3b8;">
                    @if($investment->status->value === 'completed')
                        Returned to your main balance
                    @elseif($investment->status->value === 'terminated')
                        Ended early
                    @elseif($investment->isMatured())
                        Being returned on the next payout cycle
                    @else
                        {{ $investment->matures_at->diffForHumans() }}
                    @endif
                </small>
            </div>

        </div>

        <!-- PROGRESS -->
        @php
            $total = $investment->started_at->diffInSeconds($investment->matures_at);
            $used = $investment->started_at->diffInSeconds(now());
            $progress = $total > 0 ? min(100, ($used / $total) * 100) : 0;
        @endphp

        <div class="invora-progress-block mt-4">
            <div class="progress-label">
                Progress • {{ round($progress) }}%
            </div>
            <div class="progress-bar">
                <div class="progress-fill" style="width: {{ $progress }}%"></div>
            </div>
        </div>

        <!-- CHART -->
        <div class="invora-chart-card mt-4">
            <div id="investmentChart"></div>
        </div>

        @if($investment->total_profit > 0 && !$investment->isMatured())
            <div 
                class="invora-compound-card mt-5"
                x-data="{ amount: @entangle('compoundAmount').live }"
                id="compound"
            >

                <!-- HEADER -->
                <div class="compound-top">
                    <div>
                        <h3>Reinvest Profit</h3>
                        <p>Increase your capital using earned returns</p>
                    </div>

                    <div class="compound-amount">
                        ${{ number_format($investment->total_profit, 8) }}
                        <span>available</span>
                    </div>
                </div>

                <!-- QUICK ACTIONS -->
                <div class="compound-presets">
                    @foreach([25, 50, 75, 100] as $pct)
                        <button 
                            @click="amount = (({{ $investment->total_profit }} * {{ $pct }}) / 100).toFixed(8)"
                        >
                            {{ $pct }}%
                        </button>
                    @endforeach
                </div>

                <!-- INPUT -->
                <div
                    class="compound-input-wrap"
                >
                    <span class="currency">$</span>
                    <input 
                        type="number"
                        step="0.01"
                        x-model="amount"
                        wire:model="compoundAmount"
                        placeholder="0.00"
                        inputMode="decimal"
                    />
                </div>

                <!-- LIVE IMPACT -->
                <div class="compound-impact">
                    <div>
                        <span>New Capital</span>
                        <strong x-text="(parseFloat({{ $investment->amount }}) + (parseFloat(amount) || 0)).toFixed(2)">
                            ${{ number_format((float)$investment->amount + ((float)$compoundAmount ?? 0), 2) }}
                        </strong>
                    </div>

                    <div>
                        <span>Remaining Profit</span>
                        <strong x-text="(parseFloat({{ $investment->total_profit }}) - (parseFloat(amount) || 0)).toFixed(8)">
                            ${{ number_format(max(0, (float)$investment->total_profit - ((float)$compoundAmount ?? 0)), 2) }}
                        </strong>
                    </div>
                </div>

                <!-- ACTION -->
                <button 
                    wire:click="prepareCompoundProfit"
                    class="compound-action"
                    wire:loading.attr="disabled"
                    wire:target="prepareCompoundProfit"
                >
                    <span wire:loading.remove>Reinvest Profit</span>
                    <span wire:loading class="btn-loader">
                        <span class="spinner"></span>
                        Executing...
                    </span>
                </button>

            </div>
        @endif

        <!-- END EARLY -->
        @if($canTerminate)
            <div class="end-early">
                <div>
                    <strong>End this investment early</strong>
                    <p>A {{ $exit['percent'] }}% fee applies if you stop before {{ $investment->matures_at->format('M d, Y') }}.</p>
                </div>

                <button type="button" wire:click="confirmTerminate" wire:loading.attr="disabled" wire:target="confirmTerminate">
                    Request termination
                </button>
            </div>
        @endif

        @if($canTerminate && $terminateStep > 0)
            <div class="end-modal" wire:key="end-modal-{{ $terminateStep }}" role="dialog" aria-modal="true" aria-labelledby="endModalTitle">
                <div class="end-modal-box">
                    <small>Step {{ $terminateStep }} of 2</small>

                    @if($terminateStep === 1)
                        <h4 id="endModalTitle">End this investment early?</h4>
                        <p>
                            Your investment is still running. If you wait until {{ $investment->matures_at->format('M d, Y') }},
                            your full ${{ number_format($investment->amount, 2) }} is returned with no fee.
                        </p>

                        <dl>
                            <div><dt>Capital</dt><dd>${{ number_format($investment->amount, 2) }}</dd></div>
                            <div><dt>Early exit fee ({{ $exit['percent'] }}%)</dt><dd class="is-loss">-${{ number_format($exit['fee'], 2) }}</dd></div>
                            <div><dt>You will receive</dt><dd>${{ number_format($exit['return'], 2) }}</dd></div>
                        </dl>

                        <div class="end-modal-actions">
                            <button type="button" class="keep" wire:click="cancelTerminate">Keep my investment</button>
                            <button type="button" wire:click="continueTerminate" wire:loading.attr="disabled" wire:target="continueTerminate">Continue</button>
                        </div>
                    @else
                        <div x-data="{ agreed: @entangle('terminateAgreed') }">
                            <h4 id="endModalTitle">Final confirmation</h4>
                            <p>
                                This sends a termination request for {{ $investment->bot->name }}. Once approved, the investment
                                stops earning and ${{ number_format($exit['return'], 2) }} goes to your main balance.
                                You cannot cancel the request yourself.
                            </p>

                            <label>
                                <input type="checkbox" x-model="agreed">
                                <span>I understand that I will lose ${{ number_format($exit['fee'], 2) }} and this investment will end.</span>
                            </label>

                            <div class="end-modal-actions">
                                <button type="button" class="keep" wire:click="cancelTerminate">Keep my investment</button>
                                <button type="button" class="end" wire:click="terminateInvestmentConfirmed" :disabled="!agreed" wire:loading.attr="disabled" wire:target="terminateInvestmentConfirmed">
                                    Yes, terminate
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <style>
            .end-early {
                display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;
                margin-top: 40px; padding-top: 18px; border-top: 1px solid var(--border);
            }
            .end-early strong { font-size: 14px; font-weight: 600; color: var(--text-primary); }
            .end-early p { margin-top: 2px; font-size: 12px; color: var(--text-secondary); }
            .end-early button {
                padding: 8px 14px; border-radius: 10px; font-size: 13px; font-weight: 500; cursor: pointer;
                color: #f87171; background: transparent; border: 1px solid rgba(239,68,68,0.35);
            }
            .end-early button:hover { background: rgba(239,68,68,0.08); }

            .end-modal {
                position: fixed; inset: 0; z-index: 9999; padding: 16px;
                display: flex; align-items: center; justify-content: center; background: rgba(0,0,0,0.7);
            }
            .end-modal-box {
                width: 100%; max-width: 400px; max-height: 90vh; overflow-y: auto; padding: 22px;
                border-radius: 16px; background: var(--bg-card, #0f172a); border: 1px solid var(--border);
            }
            .end-modal small { font-size: 12px; color: var(--text-secondary); }
            .end-modal h4 { margin: 4px 0 8px; font-size: 19px; font-weight: 600; color: var(--text-primary); }
            .end-modal p { font-size: 14px; line-height: 1.55; color: var(--text-secondary); }
            .end-modal dl { margin-top: 14px; font-size: 14px; }
            .end-modal dl div { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-top: 1px solid var(--border); }
            .end-modal dt { color: var(--text-secondary); }
            .end-modal dd { margin: 0; font-weight: 600; color: var(--text-primary); }
            .end-modal dd.is-loss { color: #f87171; }
            .end-modal label { display: flex; gap: 10px; margin-top: 14px; font-size: 14px; line-height: 1.5; color: var(--text-primary); cursor: pointer; }
            .end-modal label input { flex: none; width: 18px; height: 18px; margin-top: 2px; }
            .end-modal-actions { display: flex; gap: 10px; margin-top: 18px; }
            .end-modal-actions button {
                flex: 1; padding: 11px; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer;
                color: var(--text-secondary); background: transparent; border: 1px solid var(--border);
            }
            .end-modal-actions .keep { color: #fff; background: #15803d; border-color: #15803d; }
            .end-modal-actions .end { color: #fff; background: #dc2626; border-color: #dc2626; }
            .end-modal-actions button:disabled { opacity: 0.45; cursor: not-allowed; }
        </style>

    </div>

    <x-action-message 
        :showConfirm="$showConfirm" 
        :type="$type" 
        :title="$title" 
        :message="$message" 
        :warning="$warning" 
    />
</div>

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <script>
        document.addEventListener('livewire:load', () => {
            renderInvestmentChart();
        });
        document.addEventListener('livewire:navigated', renderInvestmentChart);

        function renderInvestmentChart() {
            const data = @json($investment?->cycles ?? []);

            if (!data || data.length === 0) {
                document.querySelector("#investmentChart").innerHTML =
                    `<div class="invora-empty-chart">No profit data yet</div>`;
                return;
            }

            const profits = data.map(c => parseFloat(c.profit_amount));
            const dates = data.map(c => {
                const d = new Date(c.cycle_at);
                return d.toLocaleDateString('en-US', {month: 'short', day: 'numeric' });
            });
            const fullDates = data.map(c => new Date(c.cycle_at).toDateString());

            const options = {
                chart: {
                    type: 'area',
                    height: 280,
                    toolbar: { show: false },
                    zoom: { enabled: false }
                },

                series: [{
                    name: 'Profit',
                    data: profits
                }],

                xaxis: {
                    categories: dates,
                    labels: {
                        style: { colors: '#9ca3af' }
                    }
                },

                yaxis: {
                    labels: {
                        formatter: val => '$' + val.toFixed(2),
                        style: { colors: '#9ca3af' }
                    }
                },

                grid: {
                    borderColor: 'rgba(255,255,255,0.03)', // softer lines
                    strokeDashArray: 4
                },

                stroke: {
                    curve: 'smooth',
                    width: 3
                },

                fill: {
                    type: 'gradient',
                    gradient: {
                        shadeIntensity: 0.3,
                        opacityFrom: 0.4,
                        opacityTo: 0.02
                    }
                },

                tooltip: {
                    theme: 'dark',
                    x: {
                        // val is the category position here, not a date, so use the cycle's own date
                        formatter: function (val, opts) {
                            return fullDates[opts.dataPointIndex] ?? val;
                        }
                    },
                    // y: val => '$' + val.toFixed(2)
                },

                colors: ['#22c55e']
            };

            document.querySelector("#investmentChart").innerHTML = "";
            new ApexCharts(document.querySelector("#investmentChart"), options).render();
        }   
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (window.location.hash === '#compound') {
                const el = document.querySelector('#compound');
                if (el) {
                    el.scrollIntoView({ behavior: 'smooth' });
                }
            }
        });
    </script>
@endpush