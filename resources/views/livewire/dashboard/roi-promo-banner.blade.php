<div style="display: contents">
@if($promo)
    @php
        $mult = rtrim(rtrim(number_format((float) $promo->multiplier, 2), '0'), '.');
        $target = $live ? $promo->ends_at : $promo->starts_at;

        $terms = [['icon' => 'ri-robot-2-line', 'text' => $promo->botNames()]];
        if ($promo->min_amount) $terms[] = ['icon' => 'ri-wallet-3-line', 'text' => 'From $' . number_format($promo->min_amount)];
        if ($promo->boost_duration === 'days' && $promo->boost_days) $terms[] = ['icon' => 'ri-time-line', 'text' => $promo->boost_days . '-day boost'];
        else $terms[] = ['icon' => 'ri-time-line', 'text' => 'Boost runs to maturity'];
        if ($promo->require_new_license) $terms[] = ['icon' => 'ri-key-2-line', 'text' => 'New licenses only'];
        if ($promo->audience === 'new') $terms[] = ['icon' => 'ri-user-add-line', 'text' => 'New accounts only'];
        if ($promo->require_kyc) $terms[] = ['icon' => 'ri-shield-check-line', 'text' => 'KYC required'];
        if ($promo->max_per_user) $terms[] = ['icon' => 'ri-stack-line', 'text' => $promo->max_per_user . ' per user'];

        $showSpots = $live && $promo->show_spots && $spotsLeft !== null;
        $spotsPct = $showSpots ? min(100, round(($promo->max_entries - $spotsLeft) / max(1, $promo->max_entries) * 100)) : 0;
    @endphp

    <section class="rpb rpb--{{ $promo->banner_theme }} {{ $promo->dismissible ? 'rpb--closable' : '' }}"
        x-data="{
            end: {{ $target->getTimestamp() * 1000 }},
            d: '00', h: '00', m: '00', s: '00', done: false,
            tick() {
                const t = Math.max(0, this.end - Date.now());
                const p = n => String(n).padStart(2, '0');
                this.done = t === 0;
                this.d = p(Math.floor(t / 864e5));
                this.h = p(Math.floor(t / 36e5) % 24);
                this.m = p(Math.floor(t / 6e4) % 60);
                this.s = p(Math.floor(t / 1e3) % 60);
            }
        }"
        x-init="tick(); setInterval(() => tick(), 1000)">

        <div class="rpb-glow" aria-hidden="true"></div>
        <div class="rpb-grid" aria-hidden="true"></div>

        @if($promo->dismissible)
            <button type="button" class="rpb-close" wire:click="dismiss" aria-label="Hide promo">
                <i class="ri-close-line"></i>
            </button>
        @endif

        <div class="rpb-body">
            <div class="rpb-main">
                <div class="rpb-eyebrow">
                    @if($live)
                        <span class="rpb-status"><span class="rpb-dot"></span>Live</span>
                    @else
                        <span class="rpb-status rpb-status--soon"><i class="ri-calendar-event-line"></i>Coming soon</span>
                    @endif
                    <span class="rpb-kicker">ROI Boost · {{ $promo->name }}</span>
                </div>

                <h3 class="rpb-title">{{ $promo->headlineText() }}</h3>
                <p class="rpb-desc">{{ $promo->descriptionText() }}</p>

                <ul class="rpb-terms">
                    @foreach($terms as $term)
                        <li><i class="{{ $term['icon'] }}"></i>{{ $term['text'] }}</li>
                    @endforeach
                </ul>

                <div class="rpb-actions">
                    @if($live && ($spotsLeft === null || $spotsLeft > 0))
                        <a href="{{ $ctaUrl }}" class="rpb-cta">
                            {{ $ctaLabel }} <i class="ri-arrow-right-up-line"></i>
                        </a>
                    @elseif($live)
                        <span class="rpb-cta rpb-cta--off">All spots taken</span>
                    @endif

                    @if($myPositions > 0)
                        <div class="rpb-mine">
                            <i class="ri-checkbox-circle-fill"></i>
                            <span>
                                <strong>{{ $myPositions }} boosted {{ \Illuminate\Support\Str::plural('position', $myPositions) }}</strong>
                                @if($myExtra > 0)
                                    · <em>+${{ number_format($myExtra, 2) }}</em> extra earned
                                @else
                                    · first boosted payout on the way
                                @endif
                            </span>
                        </div>
                    @endif
                </div>
            </div>

            <div class="rpb-side">
                <div class="rpb-mult">
                    <span class="rpb-label">Return multiplier</span>
                    <span class="rpb-mult-value">{{ $mult }}<em>×</em></span>
                    <span class="rpb-mult-sub">the bot's normal ROI</span>
                </div>

                @if($promo->show_countdown)
                    <div class="rpb-clock">
                        <span class="rpb-label" x-text="done ? '{{ $live ? 'Promo closed' : 'Starting now' }}' : '{{ $live ? 'Ends in' : 'Starts in' }}'">{{ $live ? 'Ends in' : 'Starts in' }}</span>
                        <div class="rpb-units">
                            <div><b x-text="d">00</b><span>Days</span></div>
                            <div><b x-text="h">00</b><span>Hrs</span></div>
                            <div><b x-text="m">00</b><span>Min</span></div>
                            <div><b x-text="s">00</b><span>Sec</span></div>
                        </div>
                    </div>
                @endif

                @if($showSpots)
                    <div class="rpb-spots">
                        <div class="rpb-spots-row">
                            <span class="rpb-label">Boosted spots</span>
                            <span class="rpb-spots-left">{{ number_format($spotsLeft) }} left</span>
                        </div>
                        <div class="rpb-bar"><span style="width: {{ $spotsPct }}%"></span></div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    @include('components.dashboard.promo-banner-styles')
@endif
</div>
