<div class="dashboard-wrapper">

    <div class="section-header">
        <h2 class="section-title">License Portfolio</h2>
        <p class="section-subtitle" style="color:var(--text-secondary);">Manage your active trading engine licenses</p>
    </div>

    @if($licenses->isEmpty())
        <div class="empty-state">
            <div class="empty-icon">⟡</div>
            <h4>No Active Licenses</h4>
            <p>You have not activated any trading engines yet.</p>
        </div>
    @else

        <div class="license-grid">
            @foreach($licenses as $license)
                @php
                    $expired = $license->expires_at->isPast();
                    $totalDays = $license->starts_at->diffInDays($license->expires_at);
                    $usedDays = $license->starts_at->diffInDays(now());
                    $progress = $totalDays > 0 ? min(100, ($usedDays / $totalDays) * 100) : 0;

                    $canUpgrade = \App\Models\Bot::where('price', '>', $license->bot->price)
                                        ->whereDoesntHave('licenses', function($q) use($license) {
                                            $q->where('user_id', $license->user_id);
                                        })
                                        ->exists();
                @endphp

                <div class="license-card">

                    <div class="license-header">
                        <div>
                            <h5 class="license-title">{{ $license->bot->name }}</h5>
                            <span class="license-id">License #{{ $license->id }}</span>
                        </div>

                        <span class="license-status {{ $expired ? 'expired' : 'active' }}">
                            {{ $expired ? 'Expired' : 'Active' }}
                        </span>
                    </div>

                    <div class="license-metrics">

                        <div class="metric">
                            <span class="metric-label">Purchase Price</span>
                            <span class="metric-value">${{ number_format($license->bot->price,2) }}</span>
                        </div>

                        <div class="metric">
                            <span class="metric-label">Expires</span>
                            <span class="metric-value">{{ $license->expires_at->format('M d, Y') }}</span>
                        </div>

                        <div class="metric">
                            <span class="metric-label">Duration</span>
                            <span class="metric-value">{{ $totalDays }} Days</span>
                        </div>

                    </div>

                    <div class="license-progress">

                        <div class="progress-meta">
                            <span>License Usage</span>
                            <span>{{ round($progress) }}%</span>
                        </div>

                        <div class="progress-bar">
                            <div class="progress-fill" style="width: {{ $progress }}%"></div>
                        </div>

                    </div>

                    <div class="license-actions">

                        @if(!$expired)
                            <button
                                wire:click="openModal({{ $license->id }})"
                                wire:loading.attr="disabled"
                                wire:target="openModal"
                                class="btn-invest">

                                <span wire:loading.remove wire:target="openModal">
                                    Deploy Capital
                                </span>

                                <span wire:loading wire:target="openModal" class="spinner"></span>

                            </button>
                        @else
                            <button
                                wire:click="openRenewModal({{ $license->id }})"
                                wire:loading.attr="disabled"
                                wire:target="openRenewModal"
                                class="btn-invest">

                                <span wire:loading.remove wire:target="openRenewModal">
                                    Renew License · ${{ number_format($license->bot->price, 2) }}
                                </span>

                                <span wire:loading wire:target="openRenewModal" class="spinner"></span>

                            </button>
                        @endif

                        @if($canUpgrade)
                            <button
                                wire:click="openUpgradeModal({{ $license->id }})"
                                class="btn-upgrade-link"
                            >
                                <span class="btn-upgrade-link" wire:loading.remove wire:target="openUpgradeModal">
                                    Upgrade License →
                                </span>

                                <span wire:loading wire:target="openUpgradeModal" class="spinner"></span>
                            </button>
                        @endif

                    </div>

                </div>

            @endforeach
        </div>
    @endif

    
    @if($showModal)
        <div class="modal-overlay" wire:click.self="$set('showModal', false)">
            <div class="modal">

                <div class="{{ $upgradeMode ? '' : 'modal-info-block' }}">
                    {{-- Header --}}
                    <div class="modal-header flex justify-between items-center modal-info-title">
                        <span>
                            {{ $renewMode ? 'Renew License' : ($upgradeMode ? 'Upgrade License' : 'Deploy Capital') }}
                        </span>
                        <button class="modal-close" wire:click="$set('showModal', false)" aria-label="Close modal">✕</button>
                    </div>

                    {{-- Info --}}
                    @if($renewMode)

                        <p class="modal-info-desc">
                            Your <span class="bot-name">{{ $selectedLicense->bot->name }}</span> license expired on
                            {{ $selectedLicense->expires_at->format('M d, Y') }}. Renewing restarts it for another
                            {{ $selectedLicense->bot->license_duration_days }} days.
                        </p>

                        <div class="modal-limits">
                            <div class="limit-item">
                                <span class="limit-label">Renewal Price</span>
                                <span class="limit-value">${{ number_format($selectedLicense->bot->price, 2) }}</span>
                            </div>

                            <div class="limit-item">
                                <span class="limit-label">New Duration</span>
                                <span class="limit-value">{{ $selectedLicense->bot->license_duration_days }} Days</span>
                            </div>
                        </div>

                    @elseif($upgradeMode)

                        <div class="license-upgrade-preview">

                            <div class="upgrade-item">
                                <span>Current Bot</span>
                                <strong>{{ $selectedLicense->bot->name }}</strong>
                            </div>

                            <div class="upgrade-arrow">→</div>

                            <div class="upgrade-item">
                                <span>Upgrade To</span>
                                <strong>
                                    @php
                                        $selectedUpgradeBot = collect($availableUpgradeBots ?? [])
                                            ->firstWhere('id', $upgradedBotId);
                                    @endphp
                                    {{ $selectedUpgradeBot->name ?? '--' }}
                                </strong>
                            </div>

                        </div>

                    @else

                        <p class="modal-info-desc">
                            Enter the amount you want to allocate to the
                            <span class="bot-name">{{ $selectedLicense->bot->name }}</span> license.
                        </p>

                        <div class="modal-limits">
                            <div class="limit-item">
                                <span class="limit-label">Minimum</span>
                                <span class="limit-value">${{ number_format($selectedLicense->bot->min_amount) }}</span>
                            </div>

                            <div class="limit-item">
                                <span class="limit-label">Maximum</span>
                                <span class="limit-value">${{ number_format($selectedLicense->bot->max_amount) }}</span>
                            </div>

                            <div class="limit-item">
                                <span class="limit-label">Lock-up</span>
                                <span class="limit-value">{{ $selectedLicense->bot->lock_days }} Days</span>
                            </div>
                        </div>

                        <p class="modal-info-desc" style="margin-top: 12px;">
                            Your full deposit is locked for {{ $selectedLicense->bot->lock_days }} days. If you start today, it is returned
                            to your main balance on <strong>{{ now()->addDays($selectedLicense->bot->lock_days)->format('M d, Y') }}</strong>
                            and you can withdraw it from then. Ending early costs a
                            {{ rtrim(rtrim($selectedLicense->bot->early_withdrawal_penalty_percent, '0'), '.') }}% fee.
                        </p>

                    @endif
                </div>

                @if($upgradeMode)
                    {{-- Bot Selector --}}
                    <div class="asset-selector">
                        <label>Select Bot</label>
                        <select class="input" wire:model.live="upgradedBotId">
                            <option>Select Bot</option>
                            @foreach ($availableUpgradeBots as $bot)
                                <option value="{{ $bot->id }}">{{ $bot->name }} - ${{ number_format($bot->price) }}</option>    
                            @endforeach
                        </select>

                        @error('upgradedBotId') <div class="error">{{ $message }}</div> @enderror
                    </div>

                    {{-- Asset Selector --}}
                    <div class="asset-selector">
                        <label>Pay With</label>
                        <select class="input" wire:model.live="asset">
                            <option value="main">Main Balance - (${{ number_format(auth()->user()->main_balance) }})</option>
                            <option value="deposit">Deposit Balance - (${{ number_format($depositBalance) }})</option>
                        </select>
                        @error('asset') <div class="error">{{ $message }}</div> @enderror
                    </div>

                    @php $plan = $this->upgradePlan; @endphp

                    @if ($plan)
                        <div class="up-plan">
                            <div class="up-plan-head">
                                <strong>Running investments</strong>
                                <span>{{ $plan['rows']->count() ? $plan['rows']->count() . ' moving to ' . $plan['bot']->name : 'None on this license' }}</span>
                            </div>

                            @if ($plan['rows']->isNotEmpty())
                                <p class="up-plan-note">
                                    Nothing is closed. Each position moves to {{ $plan['bot']->name }}, keeps its start and maturity date,
                                    and earns at the new rate ({{ rtrim(rtrim(number_format($plan['bot']->daily_return_percent, 2), '0'), '.') }}% daily) from its next payout.
                                </p>

                                <ul class="up-plan-list">
                                    @foreach ($plan['rows'] as $row)
                                        @php $inv = $row['investment']; @endphp
                                        <li>
                                            <div>
                                                <b>{{ $inv->code }}</b>
                                                <small>${{ number_format($inv->amount, 2) }} · matures {{ $inv->matures_at->format('M d, Y') }}</small>
                                            </div>
                                            @if ($row['top_up'] > 0)
                                                <span class="up-tag is-topup">+${{ number_format($row['top_up'], 2) }} top-up</span>
                                            @else
                                                <span class="up-tag">Moves as is</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>

                                @if ($plan['top_up'] > 0)
                                    <div class="up-callout">
                                        <strong>Top-up needed to carry {{ $plan['rows']->where('top_up', '>', 0)->count() > 1 ? 'these positions' : 'this position' }} over</strong>
                                        <span>
                                            {{ $plan['bot']->name }} has a minimum of ${{ number_format($plan['bot']->min_amount, 2) }} per position.
                                            The difference is added from your selected balance and locked with the investment until it matures.
                                        </span>
                                    </div>
                                @endif
                            @endif

                            <dl class="up-sum">
                                <div><dt>Upgrade fee</dt><dd>${{ number_format($plan['fee'], 2) }}</dd></div>
                                @if ($plan['top_up'] > 0)
                                    <div><dt>Investment top-ups</dt><dd>${{ number_format($plan['top_up'], 2) }}</dd></div>
                                @endif
                                <div class="is-total"><dt>Total</dt><dd>${{ number_format($plan['total'], 2) }}</dd></div>
                            </dl>

                            @if ($plan['short'] > 0)
                                <div class="up-callout is-warn">
                                    <strong>Your {{ $asset === 'deposit' ? 'deposit' : 'main' }} balance is ${{ number_format($plan['short'], 2) }} short</strong>
                                    <span>Top up your balance first so your investments can move with the upgrade, or switch to another balance.</span>
                                    <a href="{{ route('deposit') }}" class="up-link">Top up balance →</a>
                                </div>
                            @endif
                        </div>
                    @endif
                @elseif($renewMode)
                    {{-- Asset Selector --}}
                    <div class="asset-selector">
                        <label>Pay Renewal With</label>
                        <select class="input" wire:model.live="asset">
                            <option value="main">Main Balance - (${{ number_format(auth()->user()->main_balance) }})</option>
                            <option value="deposit">Deposit Balance - (${{ number_format($depositBalance) }})</option>
                        </select>
                    </div>
                @else
                    {{-- Asset Selector --}}
                    <div class="asset-selector">
                        <label>Select Asset</label>
                        <select class="input" wire:model.live="asset">
                            <option value="main">Main Balance - (${{ number_format(auth()->user()->main_balance) }})</option>
                            <option value="deposit">Deposit Balance - (${{ number_format($depositBalance) }})</option>
                        </select>
                    </div>

                    @php $boost = $this->boost; @endphp

                    {{-- ROI promo hint --}}
                    @if($boost)
                        <div class="boost-hint {{ $boost['eligible'] ? 'is-on' : '' }}">
                            <span class="boost-hint-x">{{ $boost['promo']->multiplierLabel() }}</span>
                            <div>
                                @if($boost['eligible'])
                                    <strong>This deployment earns {{ $boost['promo']->multiplierLabel() }} ROI</strong>
                                    <span>
                                        {{ $boost['promo']->name }} ·
                                        {{ $boost['promo']->boost_duration === 'days' && $boost['promo']->boost_days ? $boost['promo']->boost_days . '-day boost' : 'boosted until maturity' }}
                                    </span>
                                @else
                                    <strong>{{ $boost['promo']->name }} is live</strong>
                                    <span>{{ $boost['reason'] }}</span>
                                @endif
                            </div>
                        </div>
                    @endif

                    {{-- Amount Input --}}
                    <input 
                        type="number" 
                        class="input" 
                        wire:model{{ $boost ? '.live.debounce.500ms' : '.defer' }}="amount" 
                        placeholder="Enter amount"
                        min="0"
                        step="0.01"
                        onkeydown="return ['e','E','+','-'].includes(event.key) ? false : true"
                        inputmode="decimal"
                        pattern="^\d+(\.\d{1,2})?$"
                    >
                    @error('amount') <div class="error">{{ $message }}</div> @enderror
                @endif

                {{-- Button --}}
                @php
                    $submitAction = $renewMode ? 'prepareRenew' : ($upgradeMode ? 'prepareUpgrade' : 'prepareInvesment');
                    $submitLabel = $renewMode ? 'Confirm Renewal' : ($upgradeMode ? 'Confirm Upgrade' : 'Deploy');
                @endphp
                <button
                    wire:click="{{ $submitAction }}"
                    wire:loading.attr="disabled"
                    class="btn-modal"
                >
                    <span
                        wire:loading.remove
                        wire:target="{{ $submitAction }}"
                    >
                        {{ $submitLabel }}
                    </span>
                    <span
                        wire:loading
                        wire:target="{{ $submitAction }}"
                    >
                        Processing...
                    </span>
                </button>

            </div>
        </div>

        <style>
            .up-plan { display: grid; gap: 12px; margin: 4px 0 14px; padding: 14px; border-radius: 14px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); }
            .up-plan-head { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
            .up-plan-head strong { font-size: 14px; }
            .up-plan-head span, .up-plan-note { font-size: 12.5px; color: rgba(255,255,255,0.6); line-height: 1.5; }
            .up-plan-list { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
            .up-plan-list li { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 10px; background: rgba(0,0,0,0.2); }
            .up-plan-list b { display: block; font-size: 13px; font-family: ui-monospace, Menlo, monospace; }
            .up-plan-list small { font-size: 12px; color: rgba(255,255,255,0.55); }
            .up-tag { flex-shrink: 0; padding: 4px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 600; color: #86efac; background: rgba(34,197,94,0.1); border: 1px solid rgba(34,197,94,0.3); }
            .up-tag.is-topup { color: #fcd34d; background: rgba(245,158,11,0.1); border-color: rgba(245,158,11,0.35); }
            .up-callout { display: grid; gap: 4px; padding: 11px 13px; border-radius: 12px; background: rgba(99,102,241,0.08); border: 1px solid rgba(99,102,241,0.25); }
            .up-callout strong { font-size: 13px; }
            .up-callout span { font-size: 12.5px; color: rgba(255,255,255,0.65); line-height: 1.5; }
            .up-callout.is-warn { background: rgba(239,68,68,0.08); border-color: rgba(239,68,68,0.3); }
            .up-link { font-size: 13px; font-weight: 600; color: #a5b4fc; margin-top: 2px; }
            .up-sum { display: grid; margin: 0; border-radius: 12px; overflow: hidden; border: 1px solid rgba(255,255,255,0.08); }
            .up-sum div { display: flex; justify-content: space-between; padding: 9px 12px; font-size: 13px; }
            .up-sum div + div { border-top: 1px solid rgba(255,255,255,0.06); }
            .up-sum dt { color: rgba(255,255,255,0.6); }
            .up-sum dd { margin: 0; font-weight: 600; }
            .up-sum .is-total { background: rgba(99,102,241,0.08); }
            .up-sum .is-total dd { font-weight: 800; }

            .boost-hint {
                display: flex; align-items: center; gap: 12px;
                margin-bottom: 12px; padding: 11px 13px; border-radius: 12px;
                background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.07);
            }
            .boost-hint.is-on { background: rgba(34,197,94,0.08); border-color: rgba(34,197,94,0.3); }
            .boost-hint-x {
                flex-shrink: 0; min-width: 42px; height: 42px; padding: 0 8px; border-radius: 10px;
                display: grid; place-items: center;
                font-weight: 800; font-size: 16px; color: #64748b; background: rgba(255,255,255,0.04);
            }
            .boost-hint.is-on .boost-hint-x { color: #04120c; background: linear-gradient(135deg, #22c55e, #009A76); }
            .boost-hint strong { display: block; font-size: 13px; color: #e2e8f0; font-weight: 600; }
            .boost-hint span { display: block; font-size: 12px; color: #94a3b8; margin-top: 2px; }

            .modal-overlay {
                position: fixed;
                inset: 0;
                background: rgba(0,0,0,0.6);
                display: flex;
                justify-content: center;
                align-items: center;
                z-index: 1000;
                padding: 16px;
            }
            .modal {
                background: #0f172a;
                border-radius: 20px;
                width: 100%;
                max-width: 400px;
                padding: 24px;
                box-shadow: 0 20px 50px rgba(0,0,0,0.7);
                color: #f9fafb;
                position: relative;
                transition: all 0.3s ease;
            }
            .modal-header {
                font-size: 20px;
                font-weight: 700;
                margin-bottom: 16px;
            }
            .modal-close {
                font-size: 22px;
                font-weight: 700;
                background: none;
                border: none;
                color: #9ca3af;
                cursor: pointer;
                transition: color 0.2s;
            }
            .modal-close:hover { color: #f87171; }
            .modal-info {
                font-size: 14px;
                color: #9ca3af;
                margin-bottom: 16px;
            }
            .input {
                width: 100%;
                padding: 12px;
                border-radius: 12px;
                border: 1px solid #334155;
                background: #1e293b;
                color: #f9fafb;
                margin-bottom: 12px;
                font-size: 16px;
            }
            .error {
                font-size: 12px;
                color: #ef4444;
                margin-bottom: 12px;
            }
            .btn-modal {
                width: 100%;
                padding: 12px;
                border-radius: 12px;
                background: linear-gradient(135deg, #2563eb, #1d4ed8);
                border: none;
                color: #fff;
                font-weight: 600;
                cursor: pointer;
                transition: 0.3s ease;
            }
            .btn-modal:hover { transform: translateY(-2px); box-shadow: 0 10px 25px rgba(37,99,235,0.4); }
            .asset-selector label {
                display: block;
                font-size: 12px;
                color: #9ca3af;
                margin-bottom: 6px;
            }
            .asset-selector select {
                width: 100%;
                padding: 12px;
                border-radius: 12px;
                border: 1px solid #334155;
                background: #1e293b;
                color: #f9fafb;
                font-size: 14px;
                margin-bottom: 12px;
            }

            @media(max-width:480px){
                .modal { padding: 20px; max-width: 100%; }
                .modal-header { font-size: 18px; }
                .input, .asset-selector select, .btn-modal { padding: 10px; font-size: 16px; }
            }
        </style>
    @endif

    <x-action-message 
        :showConfirm="$showConfirm" 
        :type="$type" 
        :title="$title" 
        :message="$message" 
        :warning="$warning" 
    />

    <x-dashboard.investment-history :investments="$investments" />

</div>

