@use('App\Services\Theme\StorefrontThemeRenderer')
@use('App\Services\Theme\ThemeManager')
{{-- The storefront's look on a page that says something went wrong. What went wrong may be the very thing it would ask, so it never insists. --}}
@php($experience = request()->is('admin', 'admin/*', 'vendor', 'vendor/*', 'api/*') ? null : rescue(static fn () => app(StorefrontThemeRenderer::class)->publishedGlobalSettings(app(ThemeManager::class))['experience'] ?? null, report: false))
@if ($experience)
    @include('partials.experience.head')
    <style>
        body { --lk-font: var(--lk-font-en), var(--lk-font-ar), system-ui, sans-serif; }
        [dir="rtl"] body { --lk-font: var(--lk-font-ar), var(--lk-font-en), system-ui, sans-serif; }
        body { display: grid; place-items: center; min-height: 100vh; margin: 0; padding: 24px; background: var(--lk-background) url("{{ dynamicAsset(path: 'public/assets/lavkoo/scene/light-wide.webp') }}") center / cover; color: var(--lk-text); font-family: var(--lk-font); }
        [data-lk-mode="dark"] body { background-image: url("{{ dynamicAsset(path: 'public/assets/lavkoo/scene/dark-wide.webp') }}"); }
        .full-height { width: min(560px, 100%); padding: 48px 32px; border: 1px solid rgb(255 255 255 / .6); border-radius: 32px; background: color-mix(in srgb, var(--lk-surface) 82%, transparent); -webkit-backdrop-filter: blur(14px); backdrop-filter: blur(14px); box-shadow: 0 30px 70px -30px rgb(5 53 34 / .5), inset 0 1.5px 0 rgb(255 255 255 / .7); }
        [data-lk-mode="dark"] .full-height { border-color: rgb(247 244 234 / .24); box-shadow: 0 30px 70px -30px rgb(0 0 0 / .7); }
        .full-height .vh-100 { height: auto !important; }
        .full-height .text-primary :is(svg, img) { display: none; }
        .full-height .min-vh-100 { min-height: 0 !important; }
        .full-height a:not(.btn) { color: var(--lk-text); font-weight: 700; }
        .full-height .text-primary::before { content: ""; display: block; width: 104px; height: 64px; margin: 0 auto 8px; background: url("{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}") center / contain no-repeat; }
        [data-lk-mode="dark"] .full-height .text-primary::before { background-image: url("{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-ivory.svg') }}"); }
        .full-height :is(h1, h2, h3, h4, p) { color: var(--lk-text); font-family: inherit; }
        .full-height h2 { font-weight: 700; }
        .full-height .text-muted { color: var(--lk-muted-text) !important; }
        .full-height p { font-size: 17px; line-height: 1.8; }
        .full-height .btn > span { display: none; }
        .full-height .btn { min-height: 48px; padding: 12px 32px; border: 0; border-radius: var(--lk-r-button); background: var(--lk-primary); color: var(--lk-on-primary); }
        .full-height .btn-outline-primary { border: 1.5px solid var(--lk-primary); background: none; color: var(--lk-text); }
    </style>
@elseif (request()->is('admin', 'admin/*', 'vendor', 'vendor/*'))
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/css/entry.css') }}">
    <script>(function(){try{var chosen=localStorage.getItem('{{ request()->is('admin', 'admin/*') ? 'k-theme' : '6v_vendor_v2_theme' }}')||'';document.documentElement.setAttribute('data-k-theme',chosen.indexOf('dark')===-1?'light':'dark');}catch(e){}})();</script>
@endif
