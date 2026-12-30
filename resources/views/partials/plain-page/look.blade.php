{{--
    LAVKOO's look on a page that stands alone: it is reached from a letter or a payment page, may have no session and must not depend on a
    theme's layout. Colours, letters and the ground only; the page keeps its own words and controls. Light or dark is what this browser chose in the shop.
--}}
<script>try { document.documentElement.dataset.lkMode = localStorage.getItem('lk-mode') === 'dark' ? 'dark' : 'light'; } catch (unavailable) {}</script>
<style>
    @font-face { font-family: Tajawal; font-weight: 400; font-display: swap; src: url("{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-400-normal.woff2') }}") format("woff2"); unicode-range: U+0600-06FF, U+0750-077F, U+FB50-FDFF, U+FE70-FEFC; }
    @font-face { font-family: Tajawal; font-weight: 700; font-display: swap; src: url("{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/tajawal-arabic-700-normal.woff2') }}") format("woff2"); unicode-range: U+0600-06FF, U+0750-077F, U+FB50-FDFF, U+FE70-FEFC; }
    @font-face { font-family: Montserrat; font-weight: 100 900; font-display: swap; src: url("{{ dynamicAsset(path: 'public/assets/lavkoo/fonts/montserrat-latin-wght-normal.woff2') }}") format("woff2"); }
    :root { --ground: #F7F4EA; --ink: #0B2E22; --strong: #053522; --soft: #4F6B60; --card: rgb(255 253 247 / .92); --edge: rgb(255 255 255 / .7); --shade: rgb(5 53 34 / .5); --line: #C7D3C2; --fill: #EFEEE2; --paper: #FFFDF7; --press: #053522; --on-press: #F7F4EA; --press-near: #1E5B4C; --gold: #C9A77E; --good: #0B6348; --good-fill: #D9ECDF; --bad: #8B2844; --bad-fill: #F5E0E4; --warn: #764506; --warn-fill: #F7E6CB; color-scheme: light; }
    [data-lk-mode="dark"] { --ground: #04140D; --ink: #F1EDE0; --strong: #FBF6EA; --soft: #B9C7BC; --card: rgb(8 32 23 / .92); --edge: rgb(247 244 234 / .2); --shade: rgb(0 0 0 / .7); --line: #3C5A4D; --fill: #123427; --paper: #0C2A1F; --press: #E3C39A; --on-press: #0B2E22; --press-near: #EED6B5; --good: #63DCAF; --good-fill: #11422F; --bad: #F4AEBB; --bad-fill: #43262D; --warn: #ECD0A6; --warn-fill: #3B3A21; color-scheme: dark; }
    * { box-sizing: border-box; }
    body { display: grid; grid-template-columns: minmax(0, 1fr); place-items: center; min-height: 100vh; margin: 0; padding: 24px 16px; background: var(--ground) url("{{ dynamicAsset(path: 'public/assets/lavkoo/scene/light-wide.webp') }}") center / cover fixed; color: var(--ink); font-family: Montserrat, Tajawal, system-ui, sans-serif; line-height: 1.7; }
    .lk-card { width: min(480px, 100%); padding: 32px 28px; border: 1px solid var(--edge); border-radius: 28px; background: var(--card); box-shadow: 0 30px 70px -30px var(--shade); text-align: center; }
    .lk-card::before { content: ""; display: block; width: 168px; height: 60px; margin: 0 auto 20px; background: url("{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-logo-green.svg') }}") center / contain no-repeat; }
    [data-lk-mode="dark"] body { background-image: url("{{ dynamicAsset(path: 'public/assets/lavkoo/scene/dark-wide.webp') }}"); }
    [data-lk-mode="dark"] .lk-card::before { background-image: url("{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-logo-ivory.svg') }}"); }
    .lk-card :is(h1, h2) { margin: 0 0 12px; color: var(--strong); font-size: 21px; font-weight: 700; line-height: 1.5; }
    .lk-card p { margin: 0 0 10px; color: var(--soft); font-size: 15px; }
    .lk-card a:not(.lk-button) { color: var(--strong); font-weight: 700; }
    .lk-button { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; margin-top: 14px; padding: 10px 30px; border: 1.5px solid var(--press); border-radius: 999px; background: var(--press); color: var(--on-press); font: 700 15px/1.4 Montserrat, Tajawal, system-ui, sans-serif; text-decoration: none; cursor: pointer; }
    .lk-button:hover { background: var(--press-near); }
    .lk-button--quiet { border-color: var(--line); background: none; color: var(--strong); }
    .lk-button--quiet:hover { background: var(--fill); }
    :is(.lk-button, .lk-card a, .lk-card input):focus-visible { outline: 3px solid var(--strong); outline-offset: 2px; }
    .lk-wait { width: 44px; height: 44px; margin: 0 auto 20px; border: 3px solid var(--line); border-top-color: var(--press); border-radius: 50%; animation: lk-wait 1s linear infinite; }
    @keyframes lk-wait { to { transform: rotate(360deg); } }
    @media (prefers-reduced-motion: reduce) { .lk-wait { animation: none; } }
</style>
