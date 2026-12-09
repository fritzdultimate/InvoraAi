{{-- Google Translate runs hidden. Our own switcher saves the choice in the iv_lang cookie and copies it to googtrans. --}}
<div id="google_translate_element" class="notranslate" style="display:none"></div>

<style>
    /* stop Google from adding its top bar and pushing the page under the nav */
    html,body{top:0!important}
    body{position:static!important}
    .goog-te-banner-frame,.goog-te-balloon-frame,#goog-gt-tt,.goog-tooltip,iframe.skiptranslate,.skiptranslate>iframe,
    .goog-te-gadget,.goog-logo-link,
    .VIpgJd-ZVi9od-aZ2wEe-wOHMyf,.VIpgJd-ZVi9od-aZ2wEe-OiiCO,.VIpgJd-yAWNEb-L7lbkb,.VIpgJd-ZVi9od-ORHb-OEVmcd{display:none!important}
    .goog-text-highlight{background:none!important;box-shadow:none!important}
</style>

<script data-navigate-once>
(function () {
    const languages = @js(array_keys(config('languages')));
    const host = location.hostname;
    const canUseDomain = host.indexOf('.') > 0 && !/^\d+\.\d+\.\d+\.\d+$/.test(host);
    const past = 'expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/';

    function getCookie(name) {
        const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
        return m ? decodeURIComponent(m[1]) : null;
    }

    // Google can leave the cookie on a parent domain (.site.com), so clear every level.
    function clearGoogtrans() {
        document.cookie = 'googtrans=; ' + past;
        if (!canUseDomain) return;
        const parts = host.split('.');
        for (let i = 0; i < parts.length - 1; i++) {
            const domain = parts.slice(i).join('.');
            document.cookie = 'googtrans=; ' + past + '; domain=' + domain;
            document.cookie = 'googtrans=; ' + past + '; domain=.' + domain;
        }
    }

    function setGoogtrans(code) {
        clearGoogtrans();
        const value = '/en/' + code;
        document.cookie = 'googtrans=' + value + '; path=/';
        if (canUseDomain) document.cookie = 'googtrans=' + value + '; path=/; domain=.' + host;
    }

    // iv_lang is the source of truth; googtrans is only the copy Google reads
    const saved = getCookie('iv_lang') || (getCookie('googtrans') || '').split('/')[2] || 'en';
    window.ivLang = languages.indexOf(saved) >= 0 ? saved : 'en';

    window.ivSetLang = function (code) {
        document.cookie = 'iv_lang=' + code + '; path=/; max-age=31536000; SameSite=Lax';
        if (code === 'en') clearGoogtrans(); else setGoogtrans(code);
        location.reload();
    };

    if (window.ivLang === 'en') {
        clearGoogtrans();
        return;
    }

    setGoogtrans(window.ivLang);

    // if Google still picks another language, set its hidden dropdown directly
    function forceLang() {
        let tries = 0;
        const timer = setInterval(function () {
            const combo = document.querySelector('select.goog-te-combo');
            if (combo) {
                clearInterval(timer);
                setTimeout(function () {
                    if (combo.value === window.ivLang) return;
                    combo.value = window.ivLang;
                    combo.dispatchEvent(new Event('change'));
                }, 1500);
            } else if (++tries > 40) {
                clearInterval(timer);
            }
        }, 250);
    }

    window.googleTranslateElementInit = function () {
        new google.translate.TranslateElement({
            pageLanguage: 'en',
            includedLanguages: languages.filter(function (l) { return l !== 'en'; }).join(','),
            autoDisplay: false,
        }, 'google_translate_element');
        forceLang();
    };

    const s = document.createElement('script');
    s.src = 'https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';
    s.async = true;
    document.head.appendChild(s);
})();
</script>
