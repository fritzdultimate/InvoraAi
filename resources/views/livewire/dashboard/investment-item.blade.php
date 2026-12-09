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

        <!-- ACTION -->
        @if($investment->status->value !== 'termination_requested' && !$investment->isMatured())
            <button 
                wire:click="confirmTerminate" 
                class="invora-danger"
                wire:loading.attr="disabled"
                wire:target="confirmTerminate"
            >
                <span wire:loading.remove wire:target="confirmTerminate">
                    Request Terminate
                </span>

                <span wire:loading wire:target="confirmTerminate" class="btn-loader">
                    <span class="spinner"></span>
                    Processing...
                </span>
            </button>
        @endif

        @if($confirmingTerminate)
            <div class="invora-confirm">

                <div class="confirm-box" style="background-color: var(--bg-card)">
                    <h4 style="font-size: 20px; color: var(--text-primary)">Terminate Investment?</h4>

                    <p style="font-size: 14px; color: var(--text-secondary)">
                        You will lose a penalty fee once approved. This action cannot be undone.
                    </p>

                    <div class="confirm-actions">
                        <button wire:click="$set('confirmingTerminate', false)" style="font-size: 14px;">
                            Cancel
                        </button>

                        <button 
                            wire:click="terminateInvestmentConfirmed" 
                            class="danger text-gray-600" 
                            style="font-size: 14px;"
                            wire:loading.attr="disabled"
                            wire:target="terminateInvestmentConfirmed"
                        >
                            <span wire:loading.remove wire:target="terminateInvestmentConfirmed">
                                Yes, Continue
                            </span>

                            <span wire:loading wire:target="terminateInvestmentConfirmed" class="btn-loader">
                                <span class="spinner"></span>
                            </span>
                        </button>
                    </div>

                </div>

            </div>
        @endif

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