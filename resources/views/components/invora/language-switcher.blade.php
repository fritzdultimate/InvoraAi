@props(['align' => 'right', 'compact' => false])

@php $languages = config('languages'); @endphp

<div class="ivl notranslate" translate="no" data-ivl>
    <button type="button" class="ivl-btn" data-ivl-toggle aria-haspopup="true" aria-expanded="false" aria-label="Change language">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.7 3.9 5.7 3.9 9s-1.3 6.3-3.9 9c-2.6-2.7-3.9-5.7-3.9-9S9.4 5.7 12 3z"/>
        </svg>
        @unless ($compact)
            <span class="ivl-code" data-ivl-code>EN</span>
        @endunless
        <svg class="ivl-chev" width="9" height="9" viewBox="0 0 10 10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><path d="M2 3.5l3 3 3-3"/></svg>
    </button>

    <div class="ivl-panel ivl-{{ $align }}" data-ivl-panel role="menu" hidden>
        <p class="ivl-head">Language</p>
        <div class="ivl-list">
        @foreach ($languages as $code => [$name, $short])
            <button type="button" class="ivl-item" role="menuitem" data-ivl-lang="{{ $code }}" data-ivl-short="{{ $short }}">
                <span>{{ $name }}</span>
                <svg width="13" height="13" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8.5l3.2 3L13 4.5"/></svg>
            </button>
        @endforeach
        </div>
        <p class="ivl-note">Automatic translation. Wording may not be exact.</p>
    </div>
</div>

@once
<style>
    .ivl{position:relative;display:inline-block;line-height:1}
    .ivl-btn{display:inline-flex;align-items:center;gap:6px;height:36px;padding:0 11px;border-radius:10px;cursor:pointer;
        background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.12);color:#c9d6e2;font-size:12px;font-weight:600;letter-spacing:.05em;transition:all .2s}
    .ivl-btn:hover,.ivl.is-open .ivl-btn{color:#fff;border-color:rgba(0,176,139,.55);background:rgba(0,176,139,.08)}
    .ivl-chev{opacity:.6;transition:transform .2s}
    .ivl.is-open .ivl-chev{transform:rotate(180deg)}
    .ivl-panel{position:absolute;top:calc(100% + 10px);z-index:10000;width:230px;padding:8px;border-radius:14px;text-align:left;
        background:rgba(6,16,28,.98);border:1px solid rgba(0,176,139,.28);box-shadow:0 22px 50px rgba(0,0,0,.55);
        backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);animation:ivlIn .15s ease}
    .ivl-panel[hidden]{display:none}
    .ivl-right{right:0}
    .ivl-left{left:0}
    @keyframes ivlIn{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}
    .ivl-list{max-height:min(320px,55vh);overflow-y:auto;overscroll-behavior:contain;scrollbar-width:thin;scrollbar-color:rgba(0,176,139,.4) transparent}
    .ivl-head{margin:0;font-size:10px;letter-spacing:.16em;text-transform:uppercase;color:#6f8597;padding:6px 10px 8px}
    .ivl-item{display:flex;align-items:center;justify-content:space-between;width:100%;padding:9px 10px;border-radius:9px;border:0;
        background:none;color:#cfdbe6;font-size:13.5px;text-align:left;cursor:pointer;transition:background .15s}
    .ivl-item:hover{background:rgba(0,176,139,.1);color:#fff}
    .ivl-item svg{color:#00b08b;visibility:hidden}
    .ivl-item.on{background:rgba(0,176,139,.15);color:#fff}
    .ivl-item.on svg{visibility:visible}
    .ivl-note{margin:4px 0 0;font-size:10px;color:#5f7486;line-height:1.5;padding:8px 10px 4px;border-top:1px solid rgba(255,255,255,.07)}
</style>

<script>
(function () {
    function init(root) {
        if (root.dataset.ivlReady) return;
        root.dataset.ivlReady = '1';

        const btn = root.querySelector('[data-ivl-toggle]');
        const panel = root.querySelector('[data-ivl-panel]');
        const code = root.querySelector('[data-ivl-code]');
        const lang = window.ivLang || 'en';

        root.querySelectorAll('[data-ivl-lang]').forEach(function (item) {
            if (item.dataset.ivlLang === lang) {
                item.classList.add('on');
                if (code) code.textContent = item.dataset.ivlShort;
            }
            item.addEventListener('click', function () {
                if (window.ivSetLang) window.ivSetLang(item.dataset.ivlLang);
            });
        });

        function toggle(open) {
            panel.hidden = !open;
            root.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        btn.addEventListener('click', function (e) { e.stopPropagation(); toggle(panel.hidden); });
        document.addEventListener('click', function (e) { if (!root.contains(e.target)) toggle(false); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') toggle(false); });
    }

    function boot() { document.querySelectorAll('[data-ivl]').forEach(init); }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
    document.addEventListener('livewire:navigated', boot);
})();
</script>
@endonce
