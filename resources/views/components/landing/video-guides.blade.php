@props(['showHead' => true])

@php
    $guides = [
        [
            'slug'  => 'verify-account',
            'step'  => 'Step 1',
            'title' => 'Verify your account',
            'text'  => 'Complete identity verification in a few easy steps so your account is secure and ready to transact.',
        ],
        [
            'slug'  => 'fund-account',
            'step'  => 'Step 2',
            'title' => 'Fund your account',
            'text'  => 'Choose a wallet, scan the deposit address, and fund your account to activate your trading bot.',
        ],
        [
            'slug'  => 'withdraw-funds',
            'step'  => 'Step 3',
            'title' => 'Withdraw your funds',
            'text'  => 'Request a secure withdrawal to your wallet and track it from your dashboard until it is processed.',
        ],
        [
            'slug'  => 'refer-earn',
            'step'  => 'Bonus',
            'title' => 'Refer friends & earn',
            'text'  => 'Share your referral link anywhere you like and start earning from everyone who joins through you.',
        ],
    ];
@endphp

<style>
    .invora-guides-wrap {
        background: linear-gradient(180deg, #030b15 0%, rgba(4, 13, 24, 0.98) 100%);
        padding-top: clamp(3rem, 7vw, 5rem);
        padding-bottom: clamp(3rem, 8vw, 5.5rem);
    }
    .invora-guides-head { text-align: center; max-width: 720px; margin: 0 auto clamp(2rem, 4vw, 3rem); }
    .invora-guides-eyebrow {
        font-size: 0.78rem; font-weight: 700; letter-spacing: 0.16em; color: #00b08b; margin-bottom: 0.75rem;
    }
    .invora-guides-title {
        color: #e6edf3; font-size: clamp(1.5rem, 3.2vw, 2.2rem); font-weight: 700; line-height: 1.25; margin-bottom: 0.85rem;
    }
    .invora-guides-sub { color: #a4b4c3; font-size: clamp(0.95rem, 1.6vw, 1.05rem); line-height: 1.65; margin: 0; }

    .invora-guide-card {
        height: 100%; border: 1px solid rgba(157, 188, 212, 0.14); border-radius: 20px; overflow: hidden;
        background: linear-gradient(165deg, rgba(13, 27, 44, 0.72) 0%, rgba(6, 16, 28, 0.88) 100%);
        box-shadow: 0 20px 48px rgba(0, 0, 0, 0.28);
        transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
    }
    .invora-guide-card:hover { border-color: rgba(0, 176, 139, 0.28); box-shadow: 0 24px 56px rgba(0, 0, 0, 0.34); transform: translateY(-3px); }

    .invora-guide-media { position: relative; aspect-ratio: 848 / 464; background: #050d18; }
    .invora-guide-video { width: 100%; height: 100%; object-fit: cover; display: block; }

    .invora-guide-badge {
        position: absolute; top: 0.85rem; left: 0.85rem; z-index: 2;
        font-size: 0.72rem; font-weight: 700; letter-spacing: 0.08em; color: #d7f5ee;
        background: rgba(0, 154, 118, 0.85); padding: 0.3rem 0.7rem; border-radius: 999px; backdrop-filter: blur(4px);
    }
    .invora-guide-play {
        position: absolute; inset: 0; z-index: 3; width: 100%; height: 100%;
        display: flex; align-items: center; justify-content: center; border: 0; cursor: pointer;
        background: linear-gradient(180deg, rgba(3, 11, 21, 0.1) 0%, rgba(3, 11, 21, 0.55) 100%);
        transition: opacity 0.2s ease;
    }
    .invora-guide-play .ic {
        width: 64px; height: 64px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        background: linear-gradient(135deg, #009A76, #22c55e); box-shadow: 0 10px 28px rgba(34, 197, 94, 0.35);
        transition: transform 0.2s ease;
    }
    .invora-guide-play:hover .ic { transform: scale(1.08); }
    .invora-guide-media.is-playing .invora-guide-play { opacity: 0; pointer-events: none; }

    .invora-guide-body { padding: clamp(1.15rem, 2.2vw, 1.55rem); }
    .invora-guide-card-title { color: #e6edf3; font-size: clamp(1.05rem, 2vw, 1.2rem); font-weight: 700; margin-bottom: 0.55rem; }
    .invora-guide-card-text { color: #a4b4c3; font-size: 0.94rem; line-height: 1.6; margin: 0; }
</style>

<section class="invora-guides-wrap" aria-label="Video guides">
    <div class="container">
        @if ($showHead)
        <div class="invora-guides-head">
            <h6 class="invora-guides-eyebrow">SEE IT IN ACTION</h6>
            <h2 class="invora-guides-title">Watch how it works, step by step</h2>
            <p class="invora-guides-sub">
                Short walkthroughs for the things you'll do most on {{ config('app.public_name', 'Invora') }} —
                verify, fund, withdraw, and earn with referrals.
            </p>
        </div>
        @endif

        <div class="row g-4">
            @foreach ($guides as $g)
                <div class="col-lg-6">
                    <article class="invora-guide-card">
                        <div class="invora-guide-media">
                            <video class="invora-guide-video" preload="none" playsinline controls
                                poster="{{ asset('assets/videos/' . $g['slug'] . '.jpg') }}">
                                <source src="{{ asset('assets/videos/' . $g['slug'] . '.mp4') }}" type="video/mp4">
                                Your browser does not support the video tag.
                            </video>
                            <button type="button" class="invora-guide-play" aria-label="Play: {{ $g['title'] }}">
                                <span class="ic">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="#fff" aria-hidden="true">
                                        <path d="M8 5v14l11-7z"></path>
                                    </svg>
                                </span>
                            </button>
                            <span class="invora-guide-badge">{{ $g['step'] }}</span>
                        </div>
                        <div class="invora-guide-body">
                            <h3 class="invora-guide-card-title">{{ $g['title'] }}</h3>
                            <p class="invora-guide-card-text">{{ $g['text'] }}</p>
                        </div>
                    </article>
                </div>
            @endforeach
        </div>
    </div>

    <script>
        (function () {
            document.querySelectorAll('.invora-guide-media').forEach(function (media) {
                var video = media.querySelector('video');
                var btn = media.querySelector('.invora-guide-play');
                if (!video || !btn) return;

                btn.addEventListener('click', function () {
                    media.classList.add('is-playing');
                    video.play();
                });
                video.addEventListener('play', function () { media.classList.add('is-playing'); });
                video.addEventListener('pause', function () { if (!video.ended) media.classList.remove('is-playing'); });
                video.addEventListener('ended', function () { media.classList.remove('is-playing'); });
            });
        })();
    </script>
</section>
