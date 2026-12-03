<style>
    .invora-gcta-wrap { background: #030b15; padding: clamp(2.5rem, 6vw, 4rem) 0; }
    .invora-gcta-box {
        border: 1px solid rgba(0, 176, 139, 0.25); border-radius: 22px;
        background: linear-gradient(135deg, rgba(0, 154, 118, 0.12) 0%, rgba(6, 16, 28, 0.9) 60%);
        padding: clamp(1.6rem, 4vw, 2.6rem);
        display: flex; align-items: center; justify-content: space-between; gap: 1.5rem; flex-wrap: wrap;
    }
    .invora-gcta-box .eyebrow { font-size: 0.75rem; font-weight: 700; letter-spacing: 0.16em; color: #00b08b; margin-bottom: 0.6rem; }
    .invora-gcta-box h2 { color: #e6edf3; font-size: clamp(1.25rem, 2.6vw, 1.7rem); font-weight: 700; margin: 0 0 0.5rem; }
    .invora-gcta-box p { color: #a4b4c3; margin: 0; font-size: 0.98rem; line-height: 1.6; max-width: 540px; }
    .invora-gcta-btn {
        display: inline-flex; align-items: center; gap: 0.45rem; white-space: nowrap;
        background: linear-gradient(135deg, #009A76, #22c55e); color: #fff; font-weight: 600;
        padding: 0.85rem 1.6rem; border-radius: 12px; text-decoration: none;
        box-shadow: 0 10px 28px rgba(34, 197, 94, 0.28); transition: transform 0.2s ease, opacity 0.2s ease;
    }
    .invora-gcta-btn:hover { transform: translateY(-2px); opacity: 0.95; color: #fff; }
</style>

<section class="invora-gcta-wrap" aria-label="Watch how it works">
    <div class="container">
        <div class="invora-gcta-box">
            <div>
                <h6 class="eyebrow">SEE IT IN ACTION</h6>
                <h2>New here? Watch how it works.</h2>
                <p>Quick walkthroughs for verifying your account, funding it, withdrawing, and earning with referrals.</p>
            </div>
            <a href="{{ route('guides') }}" class="invora-gcta-btn">Watch the guides &rarr;</a>
        </div>
    </div>
</section>
