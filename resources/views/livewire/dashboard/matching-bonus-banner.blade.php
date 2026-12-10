<div style="display: contents">
@if($show)
    @php
        $max = \App\Services\Bonus\MatchingBonus::pct(\App\Services\Bonus\MatchingBonus::maxPercent($s));
        $terms = \App\Services\Bonus\MatchingBonus::terms($s);
        $countdown = $s['show_countdown'] && $target;
    @endphp

    <section class="rpb rpb--{{ $s['banner_theme'] }} {{ $s['dismissible'] ? 'rpb--closable' : '' }}"
        @if($countdown)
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
        x-init="tick(); setInterval(() => tick(), 1000)"
        @endif>

        <div class="rpb-glow" aria-hidden="true"></div>
        <div class="rpb-grid" aria-hidden="true"></div>

        @if($s['dismissible'])
            <button type="button" class="rpb-close" wire:click="dismiss" aria-label="Hide campaign">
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
                    <span class="rpb-kicker">{{ $s['campaign_name'] ?: 'Matching Deposit' }}</span>
                </div>

                <h3 class="rpb-title">{{ \App\Services\Bonus\MatchingBonus::headlineText($s) }}</h3>
                <p class="rpb-desc">{{ \App\Services\Bonus\MatchingBonus::descriptionText($s) }}</p>

                <ul class="rpb-terms">
                    @foreach($terms as $term)
                        <li><i class="{{ $term['icon'] }}"></i>{{ $term['text'] }}</li>
                    @endforeach
                </ul>

                @if($live)
                    <div class="rpb-actions">
                        <a href="{{ route('deposit') }}" class="rpb-cta">
                            {{ $s['cta_label'] ?: 'Deposit now' }} <i class="ri-arrow-right-up-line"></i>
                        </a>
                    </div>
                @endif
            </div>

            <div class="rpb-side">
                <div class="rpb-mult">
                    <span class="rpb-label">Matching bonus</span>
                    <span class="rpb-mult-value">{{ str_replace('%', '', $max) }}<em>%</em></span>
                    <span class="rpb-mult-sub">{{ count($s['tiers']) > 1 ? 'top match on your deposit' : 'matched on your deposit' }}</span>
                </div>

                @if($countdown)
                    <div class="rpb-clock">
                        <span class="rpb-label" x-text="done ? '{{ $live ? 'Campaign closed' : 'Starting now' }}' : '{{ $live ? 'Ends in' : 'Starts in' }}'">{{ $live ? 'Ends in' : 'Starts in' }}</span>
                        <div class="rpb-units">
                            <div><b x-text="d">00</b><span>Days</span></div>
                            <div><b x-text="h">00</b><span>Hrs</span></div>
                            <div><b x-text="m">00</b><span>Min</span></div>
                            <div><b x-text="s">00</b><span>Sec</span></div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    @include('components.dashboard.promo-banner-styles')
@endif
</div>
