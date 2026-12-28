{{-- Written before the page opens: the first word translated puts the reader's language in force, which is what the next line names. --}}
@php($title = translate('payment'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session()->get('direction') ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/libs/bootstrap-5/bootstrap.min.css') }}">
    @include('partials.plain-page.look')
    <style>
        .lk-card.is-wide { width: min(640px, 100%); }
        .lk-leaves { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 12px; margin: 6px 0 22px; }
        .lk-leaves__shop { width: 62px; height: 78px; border-radius: 31px 31px 10px 10px; background: var(--press) url("{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/rings.webp') }}") center / 46px no-repeat; }
        .lk-leaves i { position: relative; border-top: 3px dotted var(--line); }
        .lk-leaves i::after { content: ""; position: absolute; top: -9px; inset-inline-start: 0; width: 15px; height: 15px; border-radius: 50%; background: var(--gold); box-shadow: 0 0 0 6px color-mix(in srgb, var(--gold) 25%, transparent); animation: lk-leaves 2.4s ease-in-out infinite; }
        .lk-leaves__there { display: grid; place-items: center; min-width: 96px; height: 78px; padding: 0 14px; border: 1.5px solid var(--line); border-radius: 18px; background: var(--paper); color: var(--strong); font-weight: 700; }
        .lk-leaves__sum { margin: 0 0 16px; padding: 4px 18px; border-radius: 18px; background: var(--fill); }
        .lk-leaves__sum div { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 11px 0; }
        .lk-leaves__sum div + div { border-top: 1px solid var(--line); }
        .lk-leaves__sum dt { color: var(--soft); font-size: 15px; font-weight: 400; }
        .lk-leaves__sum dd { margin: 0; color: var(--strong); font-weight: 700; }
        .lk-later { animation: lk-later 8s step-end both; }
        @keyframes lk-leaves { from { inset-inline-start: 0; } to { inset-inline-start: calc(100% - 15px); } }
        @keyframes lk-later { from { visibility: hidden; } to { visibility: visible; } }
        @media (prefers-reduced-motion: reduce) { .lk-leaves i::after { inset-inline-start: calc(50% - 7px); animation: none; } }
    </style>

    @stack('script')
</head>
<body>
    @yield('content')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/bootstrap-5/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
