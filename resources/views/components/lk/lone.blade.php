@props(['title', 'heading' => null, 'scene' => 'rings', 'shape' => 'arch', 'code' => null, 'night' => false])
{{-- A page that stands alone: a refusal, a shop that is stopped, the last page of a letter. It draws itself without a database (App\Services\Storefront\LonePage), so a page asks LonePage::speak() before its
     first word. shape: arch | lens | halves | bell; `night` darkens the whole page. Slots: default (the words), do (the way on), head, more. --}}
@php
    $experience = \App\Services\Storefront\LonePage::look();
    $panel = \App\Services\Storefront\LonePage::panel();
    $home = \App\Services\Storefront\LonePage::home();
    [$ownTabIcon, $ownHomeScreenIcon] = [getStorageImages(path: null, type: 'own-icon'), getStorageImages(path: null, type: 'own-app-icon')];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ session()->get('direction') ?? 'ltr' }}"{{ \App\Services\Localization\NamesOfTheMonths::onAPage() }}>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    {{ $head ?? '' }}
    <link rel="apple-touch-icon" href="{{ $web_config['fav_icon']['path'] ?? $ownHomeScreenIcon ?? '' }}">
    <link rel="icon" href="{{ $web_config['fav_icon']['path'] ?? $ownTabIcon ?? '' }}">
    @include('partials.experience.head')
    @if ($panel)
        <script>(function (root) { try { var chosen = localStorage.getItem('{{ $panel === 'admin' ? 'k-theme' : '6v_vendor_v2_theme' }}') || ''; root.dataset.lkMode = root.dataset.kTheme = chosen.indexOf('dark') === -1 ? 'light' : 'dark'; } catch (e) {} })(document.documentElement);</script>
    @endif
    <x-lk.area name="lone" here />
</head>
<body class="lk">
<main {{ $attributes->class(['lk-lone', "is-{$shape}"]) }} @if ($night) data-lk-scheme="dark" @endif>
    <a class="lk-lone__mark" href="{{ $home }}" aria-label="{{ translate('home') }}"></a>
    <div class="lk-lone__said">
        <h1>{{ $heading ?? $title }}</h1>
        {{ $slot }}
        @isset($do)<div class="lk-lone__do">{{ $do }}</div>@endisset
        {{ $more ?? '' }}
    </div>
    <div class="lk-lone__night" data-lk-scheme="dark" aria-hidden="true"><x-lk.scene :name="$scene" :height="300" early /></div>
    @if ($code)<p class="lk-lone__code"><bdi>{{ $code }}</bdi></p>@endif
</main>
</body>
</html>
