@props(['title', 'heading', 'lead' => null, 'line', 'panel' => 'vendor'])
@php($themeKey = $panel === 'admin' ? 'k-theme' : '6v_vendor_v2_theme')
<!DOCTYPE html>
<html lang="{{ \App\Services\Localization\LanguageOfAFolder::of(str_replace('_', '-', app()->getLocale())) }}" dir="{{ session('direction') === 'rtl' || \App\Services\Localization\LanguageOfAFolder::isWrittenFromRightToLeft(app()->getLocale()) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="nofollow, noindex">
    <meta name="_token" content="{{ csrf_token() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>{{ $title }}</title>
    <link rel="shortcut icon" href="{{ getStorageImages(path: getWebConfig(name: 'company_fav_icon'), type: 'own-icon') }}">
    {{ $styles ?? '' }}
    {!! ToastMagic::styles() !!}
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/css/entry.css') }}">
    <script>(function(){try{var chosen=localStorage.getItem('{{ $themeKey }}')||'';document.documentElement.setAttribute('data-k-theme',chosen.indexOf('dark')===-1?'light':'dark');}catch(e){}})();</script>
    @include('layouts.partials._script-words')
</head>
<body class="k-entry">
<main id="content" class="k-entry__frame">
    <section class="k-entry__brand">
        <img class="k-entry__mark" src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-ivory.svg') }}" alt="">
        <div>
            <p class="k-entry__line">{{ $line }}</p>
            {{ $under ?? '' }}
        </div>
    </section>
    <section class="k-entry__door">
        <div class="k-entry__form">
            <a class="k-entry__logo" href="{{ route('home') }}">
                <img src="{{ getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'own-logo') }}" alt="{{ getWebConfig(name: 'company_name') }}">
            </a>
            <h1>{{ $heading }}</h1>
            @if ($lead)
                <p class="k-entry__lead">{{ $lead }}</p>
            @endif
            {{ $slot }}
            <p class="k-entry__foot"><bdi dir="ltr">© {{ date('Y') }} {{ getWebConfig(name: 'company_name') }}</bdi></p>
        </div>
    </section>
</main>
<span id="message-copied_success" data-text="{{ translate('copied_successfully') }}"></span>
{{ $scripts ?? '' }}
{!! ToastMagic::scripts() !!}
<script>['DOMContentLoaded', 'load'].forEach((ready) => window.addEventListener(ready, () => document.querySelector('.toast-container')?.classList.add('k-night')));</script>
@if ($errors->any())
    <script>
        'use strict';
        @foreach ($errors->all() as $error)
            toastMagic.error(@json($error));
        @endforeach
    </script>
@endif
{{ $after ?? '' }}
</body>
</html>
