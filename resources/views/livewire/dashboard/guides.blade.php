<div class="dg-page">
    <section class="dg-hero">
        <div>
            <p class="dg-eyebrow">Video guides</p>
            <h1 class="dg-title">Learn {{ config('app.public_name', 'Invora') }} in a few minutes</h1>
            <p class="dg-sub">Short walkthroughs for the things you'll do most: verify your account, fund it, withdraw your earnings, and earn with referrals. Watch them in order or jump to what you need.</p>
        </div>
        <ul class="dg-steps" aria-label="Guides">
            @foreach ($guides as $i => $g)
                <li><a href="#guide-{{ $g['slug'] }}"><span>{{ $i + 1 }}</span>{{ $g['title'] }}</a></li>
            @endforeach
        </ul>
    </section>

    <div class="dg-grid">
        @foreach ($guides as $g)
            <article class="dg-card" id="guide-{{ $g['slug'] }}" wire:key="guide-{{ $g['slug'] }}">
                <div class="dg-media">
                    <video class="dg-video" preload="none" playsinline controls poster="{{ asset('assets/videos/' . $g['slug'] . '.jpg') }}">
                        <source src="{{ asset('assets/videos/' . $g['slug'] . '.mp4') }}" type="video/mp4">
                        Your browser does not support the video tag.
                    </video>
                    <button type="button" class="dg-play" aria-label="Play: {{ $g['title'] }}">
                        <span><svg width="22" height="22" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg></span>
                    </button>
                    <span class="dg-badge">{{ $g['step'] }}</span>
                </div>
                <div class="dg-body">
                    <h2 class="dg-card-title">{{ $g['title'] }}</h2>
                    <p class="dg-card-text">{{ $g['text'] }}</p>
                    @if (\Illuminate\Support\Facades\Route::has($g['route']))
                        <a href="{{ route($g['route']) }}" class="dg-cta">{{ $g['cta'] }} <iconify-icon icon="solar:arrow-right-linear"></iconify-icon></a>
                    @endif
                </div>
            </article>
        @endforeach
    </div>

    <section class="dg-help">
        <iconify-icon icon="solar:chat-round-dots-bold" class="dg-help-icon"></iconify-icon>
        <div>
            <strong>Still stuck?</strong>
            <p>Our support team is happy to walk you through anything the videos don't cover.</p>
        </div>
        <a href="{{ route('support.create') }}" class="dg-cta dg-cta-ghost">Open a ticket</a>
    </section>

    <style>
        .dg-page { display: grid; gap: 22px; }
        .dg-hero { display: grid; gap: 18px; padding: clamp(20px, 3vw, 32px); border-radius: 20px; border: 1px solid rgba(0, 176, 139, .22);
            background: radial-gradient(120% 140% at 0% 0%, rgba(0, 176, 139, .16), transparent 55%), linear-gradient(165deg, rgba(13, 27, 44, .85), rgba(6, 16, 28, .95)); }
        .dg-eyebrow { margin: 0 0 6px; font-size: 11.5px; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; color: #00b08b; }
        .dg-title { margin: 0 0 8px; font-size: clamp(1.35rem, 2.6vw, 1.9rem); font-weight: 700; color: #e6edf3; line-height: 1.25; }
        .dg-sub { margin: 0; max-width: 680px; font-size: 14.5px; line-height: 1.65; color: #a4b4c3; }
        .dg-steps { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
        .dg-steps a { display: inline-flex; align-items: center; gap: 8px; padding: 7px 12px 7px 7px; border-radius: 999px; font-size: 13px; font-weight: 600;
            color: #d7e3ee; background: rgba(255, 255, 255, .04); border: 1px solid rgba(255, 255, 255, .1); transition: border-color .2s, background .2s; }
        .dg-steps a:hover { border-color: rgba(0, 176, 139, .5); background: rgba(0, 176, 139, .08); }
        .dg-steps span { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; font-size: 11.5px; color: #fff; background: linear-gradient(135deg, #009A76, #22c55e); }

        .dg-grid { display: grid; gap: 18px; grid-template-columns: minmax(0, 1fr); }
        .dg-card { display: flex; flex-direction: column; overflow: hidden; border-radius: 18px; scroll-margin-top: 90px;
            border: 1px solid rgba(157, 188, 212, .14); background: linear-gradient(165deg, rgba(13, 27, 44, .72), rgba(6, 16, 28, .88));
            box-shadow: 0 20px 48px rgba(0, 0, 0, .25); transition: border-color .2s, transform .2s; }
        .dg-card:hover { border-color: rgba(0, 176, 139, .3); transform: translateY(-2px); }
        .dg-media { position: relative; aspect-ratio: 848 / 464; background: #050d18; }
        .dg-video { display: block; width: 100%; height: 100%; object-fit: cover; }
        .dg-badge { position: absolute; top: 12px; left: 12px; z-index: 2; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700;
            letter-spacing: .08em; color: #d7f5ee; background: rgba(0, 154, 118, .85); backdrop-filter: blur(4px); }
        .dg-play { position: absolute; inset: 0; z-index: 3; display: flex; align-items: center; justify-content: center; width: 100%; border: 0; cursor: pointer;
            background: linear-gradient(180deg, rgba(3, 11, 21, .1), rgba(3, 11, 21, .55)); transition: opacity .2s; }
        .dg-play span { display: grid; place-items: center; width: 60px; height: 60px; border-radius: 50%;
            background: linear-gradient(135deg, #009A76, #22c55e); box-shadow: 0 10px 28px rgba(34, 197, 94, .35); transition: transform .2s; }
        .dg-play:hover span { transform: scale(1.08); }
        .dg-media.is-playing .dg-play { opacity: 0; pointer-events: none; }
        .dg-body { display: flex; flex-direction: column; gap: 8px; flex: 1; padding: 18px 20px 20px; }
        .dg-card-title { margin: 0; font-size: 1.08rem; font-weight: 700; color: #e6edf3; }
        .dg-card-text { margin: 0; font-size: 14px; line-height: 1.6; color: #a4b4c3; flex: 1; }
        .dg-cta { display: inline-flex; align-items: center; gap: 6px; width: fit-content; margin-top: 6px; padding: 9px 14px; border-radius: 10px;
            font-size: 13.5px; font-weight: 600; color: #fff; background: linear-gradient(135deg, #009A76, #16a34a); transition: filter .2s; }
        .dg-cta:hover { filter: brightness(1.1); color: #fff; }
        .dg-cta-ghost { background: rgba(255, 255, 255, .05); border: 1px solid rgba(255, 255, 255, .14); }

        .dg-help { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; padding: 18px 20px; border-radius: 16px;
            border: 1px dashed rgba(255, 255, 255, .14); background: rgba(255, 255, 255, .02); }
        .dg-help-icon { font-size: 30px; color: #00b08b; }
        .dg-help div { flex: 1; min-width: 200px; }
        .dg-help strong { color: #e6edf3; font-size: 14.5px; }
        .dg-help p { margin: 2px 0 0; font-size: 13.5px; color: #a4b4c3; }
        .dg-help .dg-cta { margin-top: 0; }

        @media (min-width: 900px) { .dg-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    </style>

    <script>
        (function () {
            document.querySelectorAll('.dg-media').forEach(function (media) {
                if (media.dataset.ready) return;
                media.dataset.ready = '1';
                const video = media.querySelector('video');
                const btn = media.querySelector('.dg-play');

                btn.addEventListener('click', function () { video.play(); });
                video.addEventListener('play', function () {
                    media.classList.add('is-playing');
                    // only one video plays at a time
                    document.querySelectorAll('.dg-video').forEach(function (other) { if (other !== video) other.pause(); });
                });
                video.addEventListener('pause', function () { if (!video.ended) media.classList.remove('is-playing'); });
                video.addEventListener('ended', function () { media.classList.remove('is-playing'); });
            });
        })();
    </script>
</div>
