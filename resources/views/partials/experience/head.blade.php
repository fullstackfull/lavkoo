@use('App\Services\Theme\Experience\ExperienceStyles')
<style id="lk-experience">{!! ExperienceStyles::css($experience) !!}</style>
@if (session('direction') === 'rtl')
    <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-400-normal.woff2') }}">
    <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-700-normal.woff2') }}">
@else
    <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/montserrat-latin-wght-normal.woff2') }}">
@endif
<link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo/css/signature.css') }}">
<meta name="theme-color" content="{{ $experience[$experience['appearance']['color_mode'] === 'dark' ? 'dark' : 'light']['background'] }}">
{{-- Settled before the first paint, from the visitor's own browser: the page a cache keeps is the same for everyone. --}}
<script>
    (function (root) {
        var asked = {{ $experience['appearance']['allow_toggle'] ? 'true' : 'false' }}, mode = '{{ $experience['appearance']['color_mode'] }}', level = '{{ $experience['motion']['level'] }}';
        var levels = ['off', 'subtle', 'elegant', 'enhanced'], likes = function (query) { return window.matchMedia && matchMedia(query).matches; };
        try {
            var store = window.localStorage;
            mode = (asked && store.getItem('lk-mode')) || mode;
            var wanted = levels.indexOf(store.getItem('lk-motion'));
            level = wanted > -1 && wanted < levels.indexOf(level) ? levels[wanted] : level;
        } catch (unavailable) {}
        root.dataset.lkMode = root.dataset.kTheme = mode === 'system' ? (likes('(prefers-color-scheme: dark)') ? 'dark' : 'light') : (mode === 'dark' ? 'dark' : 'light');
        var net = navigator.connection || {}, slow = net.saveData || /2g|3g/.test(net.effectiveType || '');
        var weak = net.saveData || (navigator.deviceMemory && navigator.deviceMemory <= 2) || (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 2);
        if (weak || likes('(prefers-reduced-transparency: reduce)')) root.classList.add('lk-lite');
        if (slow) root.classList.add('lk-slow');
        if ((weak || slow) && levels.indexOf(level) > 1) level = levels[levels.indexOf(level) - 1];
        root.dataset.lkMotion = likes('(prefers-reduced-motion: reduce)') ? 'off' : level;
        root.classList.add('lk-js');
        window.addEventListener('pagereveal', function (event) { window.lkReveal && window.lkReveal(event); });
        window.lkReveal = function (event) {
            if (!event.viewTransition) return;
            var from = window.navigation && navigation.activation && navigation.activation.from;
            if (root.dataset.lkMotion === 'off' || !from) return event.viewTransition.skipTransition();
            root.dataset.lkFrom = from.url;
            var card = root.dataset.lkMotion !== 'subtle' && window.lkCard && window.lkCard(from.url);
            if (card) {
                card.style.viewTransitionName = 'lk-product';
                event.viewTransition.finished.finally(function () { card.style.viewTransitionName = ''; });
            }
        };
        window.lkCard = function (url) {
            var links = document.querySelectorAll('main a[href], .theme-builder-sections a[href], .product-single-hover a[href]');
            for (var i = 0; i < links.length; i++) {
                if (links[i].href === url && links[i].querySelector('img')) return links[i].querySelector('img');
            }
            return null;
        };
    })(document.documentElement);
</script>
