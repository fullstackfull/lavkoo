<!DOCTYPE html>
{{-- The way in before there is a shop: the pages of the opening, of the licence and of an update. With every step the door on the left opens a little further.
     No database can be asked here, so every word comes from the language files and no setting is read. --}}
@php
    $step ??= null;
    $door = \App\Services\Theme\Scenes::of(name: 'door_open');
    $isOpen = (int) round(($step ?? 0) / 6 * ($door['frames'] - 1));
    $stepsOfTheOpening = [1 => 'the_server', 2 => 'purchase_details', 3 => 'the_database', 4 => 'bring_in_the_data', 5 => 'the_account_of_the_manager'];
@endphp
<html lang="{{ $say->code }}" dir="{{ $say->direction() }}">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="nofollow, noindex">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title')</title>
    <link rel="shortcut icon" href="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/css/intlTelInput.css') }}">
    {!! ToastMagic::styles() !!}
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/css/entry.css') }}">
    <script>(function(){try{var chosen=localStorage.getItem('k-theme')||'';document.documentElement.setAttribute('data-k-theme',chosen.indexOf('dark')===-1?'light':'dark');}catch(e){}})();</script>
</head>
<body class="k-entry k-opening">
<main class="k-entry__frame">
    <section class="k-entry__brand k-opening__side">
        <img class="k-entry__mark" src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-ivory.svg') }}" alt="">
        <span class="k-opening__door" aria-hidden="true" style="--door:url('{{ dynamicAsset(path: 'public/assets/lavkoo/scenes/' . $door['file']) }}');--frames:{{ $door['frames'] }};--open:{{ $isOpen }};--before:{{ max(0, $isOpen - 3) }}"></span>
        @if ($step === null)
            <p class="k-entry__line">@yield('title')</p>
        @else
            <p class="k-entry__line">{{ $say($step === 6 ? 'the_shop_is_open' : 'five_small_steps_and_your_shop_opens_its_doors') }}</p>
            <ol class="k-opening__way" aria-label="{{ $say('opening_the_shop') }}">
                @foreach ($stepsOfTheOpening as $number => $name)
                    <li class="{{ $number < $step ? 'is-done' : '' }}" @if ($number === $step) aria-current="step" @endif><i aria-hidden="true">@if ($number < $step)<x-k.icon name="check" :size="13" />@else{{ $number }}@endif</i><span>{{ $say($name) }}</span></li>
                @endforeach
            </ol>
        @endif
    </section>
    <section class="k-entry__door">
        <div class="k-entry__form k-opening__desk">
            <span class="k-entry__logo"><img src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-logo-green.svg') }}" alt="LAVKOO"></span>
            @yield('content')
            <p class="k-entry__foot">© {{ date('Y') }} LAVKOO</p>
        </div>
    </section>
</main>

<script src="{{ dynamicAsset(path: 'public/assets/new/back-end/libs/jquery/jquery-3.7.1.min.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/installation/assets/js/script.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/back-end/js/installation.js') }}"></script>
<span class="system-default-country-code" data-value="{{ \App\Services\Storefront\HomeCountry::code() }}"></span>
<script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/intlTelInput.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/utils.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/backend/libs/intl-tel-input/js/intlTelInout-validation.js') }}"></script>
{!! ToastMagic::scripts() !!}
@if (isset($errors) && $errors->any())
    <script>
        'use strict';
        @foreach ($errors->all() as $error)
            toastMagic.error(@json($error));
        @endforeach
    </script>
@endif
</body>
</html>
