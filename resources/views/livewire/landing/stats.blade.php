<div wire:poll.30s.visible>
    @if ($stats)
        <section class="iv-stats-area">
            <div class="container">
                <div class="iv-stats-live"><span></span> Live on {{ config('app.public_name') }}</div>

                <div class="iv-stats">
                    @isset($stats['users'])
                        <div class="iv-stat" x-data="ivCount(() => $wire.stats.users, '')">
                            <div class="iv-stat-value notranslate" translate="no" x-text="text">{{ number_format($stats['users']) }}</div>
                            <div class="iv-stat-label">Registered users</div>
                        </div>
                    @endisset

                    @isset($stats['deposits'])
                        <div class="iv-stat" x-data="ivCount(() => $wire.stats.deposits, '$')">
                            <div class="iv-stat-value notranslate" translate="no" x-text="text">${{ number_format($stats['deposits']) }}</div>
                            <div class="iv-stat-label">Total deposited</div>
                        </div>
                    @endisset
                </div>
            </div>
        </section>
    @endif

    <style>
        .iv-stats-area{padding:40px 0}
        .iv-stats-live{display:flex;align-items:center;justify-content:center;gap:8px;color:#9aa4b2;font-size:14px;margin-bottom:18px}
        .iv-stats-live span{width:8px;height:8px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 0 rgba(34,197,94,.6);animation:ivPulse 2s infinite}
        .iv-stats{display:flex;flex-wrap:wrap;justify-content:center;gap:20px}
        .iv-stat{flex:1 1 240px;max-width:360px;text-align:center;padding:26px 20px;border-radius:16px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08)}
        .iv-stat-value{font-size:40px;font-weight:700;color:#fff;line-height:1.1}
        .iv-stat-label{margin-top:6px;color:#9aa4b2}
        @keyframes ivPulse{70%{box-shadow:0 0 0 8px rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
    </style>

    <script>
        // counts up to the number, and again from the old number when the next refresh brings a new one
        window.ivCount = window.ivCount || function (value, prefix) {
            return {
                text: '',
                shown: 0,
                init() {
                    this.go(value());
                    this.$watch(value, (to) => this.go(to));
                },
                go(to) {
                    const from = this.shown;
                    const start = performance.now();
                    const step = (now) => {
                        const t = Math.min((now - start) / 1200, 1);
                        this.shown = from + (to - from) * (1 - Math.pow(1 - t, 3));
                        this.text = prefix + Math.round(this.shown).toLocaleString('en-US');
                        if (t < 1) requestAnimationFrame(step);
                    };
                    requestAnimationFrame(step);
                },
            };
        };
    </script>
</div>
