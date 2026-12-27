{{--
    LAVKOO's look on a page that stands alone: it is reached from a letter or a payment page, may have no session and must not depend on a
    theme's layout. Colours, letters and the ground only; the page keeps its own words and controls.
--}}
<style>
    @font-face { font-family: Tajawal; font-weight: 400; font-display: swap; src: url("{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-400-normal.woff2') }}") format("woff2"); unicode-range: U+0600-06FF, U+0750-077F, U+FB50-FDFF, U+FE70-FEFC; }
    @font-face { font-family: Tajawal; font-weight: 700; font-display: swap; src: url("{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-700-normal.woff2') }}") format("woff2"); unicode-range: U+0600-06FF, U+0750-077F, U+FB50-FDFF, U+FE70-FEFC; }
    @font-face { font-family: Montserrat; font-weight: 100 900; font-display: swap; src: url("{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/montserrat-latin-wght-normal.woff2') }}") format("woff2"); }
    * { box-sizing: border-box; }
    body { display: grid; place-items: center; min-height: 100vh; margin: 0; padding: 24px 16px; background: #F7F4EA url("{{ dynamicAsset(path: 'public/assets/lavkoo/scene/light-wide.webp') }}") center / cover fixed; color: #0B2E22; font-family: Montserrat, Tajawal, system-ui, sans-serif; line-height: 1.7; }
    .lk-card { width: min(480px, 100%); padding: 32px 28px; border: 1px solid rgb(255 255 255 / .7); border-radius: 28px; background: rgb(255 253 247 / .9); box-shadow: 0 30px 70px -30px rgb(5 53 34 / .5); text-align: center; }
    .lk-card::before { content: ""; display: block; width: 168px; height: 60px; margin: 0 auto 20px; background: url("{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-logo-green.svg') }}") center / contain no-repeat; }
    .lk-card :is(h1, h2) { margin: 0 0 12px; color: #053522; font-size: 21px; font-weight: 700; line-height: 1.5; }
    .lk-card p { margin: 0 0 10px; color: #4F6B60; font-size: 15px; }
    .lk-card a:not(.lk-button) { color: #053522; font-weight: 700; }
    .lk-button { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; margin-top: 14px; padding: 10px 30px; border: 1.5px solid #053522; border-radius: 999px; background: #053522; color: #F7F4EA; font: 700 15px/1.4 Montserrat, Tajawal, system-ui, sans-serif; text-decoration: none; cursor: pointer; }
    .lk-button:hover { background: #1E5B4C; }
    .lk-button--quiet { background: none; color: #053522; }
    .lk-button--quiet:hover { background: #F7F4EA; }
    :is(.lk-button, .lk-card a, .lk-card input):focus-visible { outline: 3px solid #C9A77E; outline-offset: 2px; }
    .lk-wait { width: 44px; height: 44px; margin: 0 auto 20px; border: 3px solid #C7D3C2; border-top-color: #053522; border-radius: 50%; animation: lk-wait 1s linear infinite; }
    @keyframes lk-wait { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .lk-wait { animation: none; } }
</style>
