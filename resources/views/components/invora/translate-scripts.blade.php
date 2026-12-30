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

    // The browser's own translate (Chrome, Safari, phones set to another language) can run
    // while the site is in English, so amounts are always marked. Google only loads for other languages.
    const english = window.ivLang === 'en';
    if (english) clearGoogtrans(); else setGoogtrans(window.ivLang);

    // Money always stays as written ($1,234.56). Every amount is marked notranslate before Google reads it.
    const money = /(?:[+\-]\s?)?\$(?:\s?\d[\d,]*(?:\.\d+)?(?:\s?[KMB]\b)?\+?)?(?:\s?(?:USDT|USDC|USD)\b)?|\d[\d,]*(?:\.\d+)?\s?(?:USDT|USDC|USD|BTC|ETH)\b|\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d*\.\d+|\b(?:USDT|USDC|USD)\b/g;
    const skip = 'script,style,textarea,noscript,font,.notranslate,[translate="no"]';

    function lock(el) {
        el.classList.add('notranslate');
        el.setAttribute('translate', 'no');
        return el;
    }

    function protectText(node) {
        const text = node.nodeValue;
        const parent = node.parentElement;
        if (!parent || !/[$\d]|USD/.test(text) || parent.closest(skip)) return;

        const parts = text.match(money);
        if (!parts) return;

        const onlyMoney = !/\p{L}/u.test(text.replace(money, ''));
        const alone = Array.from(parent.childNodes).every(function (n) {
            return n === node || n.nodeType === 8 || (n.nodeType === 3 && !n.nodeValue.trim());
        });

        if ((onlyMoney && alone) || parent.namespaceURI !== 'http://www.w3.org/1999/xhtml') {
            lock(parent);
            return;
        }

        // amount inside a sentence: lock just the amount, the words still get translated
        const wrap = document.createElement('iv-text');
        let last = 0;
        text.replace(money, function (match, index) {
            wrap.append(text.slice(last, index));
            const amount = lock(document.createElement('iv-money'));
            amount.textContent = match;
            wrap.append(amount);
            last = index + match.length;
        });
        wrap.append(text.slice(last));
        node.replaceWith(wrap);
    }

    function protectMoney(root) {
        if (root.nodeType === 3) return protectText(root);
        if (root.nodeType !== 1) return;
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        const nodes = [];
        while (walker.nextNode()) nodes.push(walker.currentNode);
        nodes.forEach(protectText);
    }

    function start() {
        protectMoney(document.body);

        // Livewire and live prices keep changing the page. A Livewire update also removes our mark, so put it back.
        new MutationObserver(function (changes) {
            changes.forEach(function (c) {
                if (c.type === 'childList') c.addedNodes.forEach(protectMoney);
                else protectMoney(c.target);
            });
        }).observe(document.documentElement, {
            childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['translate'],
        });

        if (english) return;

        const s = document.createElement('script');
        s.src = 'https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit';
        s.async = true;
        document.head.appendChild(s);
    }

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

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
</script>
