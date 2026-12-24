<!DOCTYPE html>
<?php
$companyLogo = getWebConfig(name: 'company_web_logo');
$companyEmail = getWebConfig(name: 'company_email');
$lang = \App\Utils\Helpers::default_lang();
$languages = getWebConfig(name: 'language') ?? [];
$direction = collect(is_array($languages) ? $languages : [])->firstWhere('code', $lang)['direction'] ?? 'ltr';
$direction = strtolower($direction) === 'rtl' ? 'rtl' : 'ltr';
?>
<html lang="{{ $lang }}" dir="{{ $direction }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
    <style>
        body {
            margin: 0;
            padding: 24px 12px;
            font-family: 'Segoe UI', Tahoma, Arial, sans-serif;
            font-size: 14px;
            line-height: 22px;
            color: #737883;
            background: #f7fbff;
        }
        h2, h3 { color: #334257; margin: 0 0 8px; }
        .wrap { max-width: 540px; margin: 0 auto; background: #fff; border-radius: 10px; padding: 28px 24px; text-align: start; }
        .brand { text-align: center; margin-bottom: 20px; }
        .brand img { max-height: 46px; }
        .cta { display: inline-block; padding: 12px 28px; border-radius: 6px; background: #006161;
               color: #fff !important; text-decoration: none; font-weight: 600; }
        .cta-wrap { text-align: center; margin: 22px 0 8px; }
        .foot { text-align: center; color: #9aa4b2; font-size: 12px; margin-top: 22px; line-height: 20px; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="brand">
        @if ($companyLogo)
            <img src="{{ getStorageImages(path: $companyLogo, type: 'backend-logo') }}" alt="{{ $companyName }}">
        @else
            <h2>{{ $companyName }}</h2>
        @endif
    </div>

    {{-- The issue is written in one language and read in the reader's own page, so each block takes the direction of its own words. --}}
    <h3 dir="auto">{{ $title }}</h3>
    @foreach ($paragraphs as $paragraph)
        <p dir="auto">{!! nl2br(e($paragraph)) !!}</p>
    @endforeach

    <div class="cta-wrap">
        <a class="cta" href="{{ $shopUrl }}">{{ translate('shop_now') }}</a>
    </div>

    <div class="foot">
        {{ $companyName }}@if ($companyEmail) &middot; {{ $companyEmail }} @endif<br>
        {{ translate('you_receive_this_newsletter_because_you_signed_up_for_it') }}<br>
        <a href="{{ $unsubscribeUrl }}">{{ translate('stop_offers_and_news_by_email') }}</a>
    </div>
</div>
</body>
</html>
