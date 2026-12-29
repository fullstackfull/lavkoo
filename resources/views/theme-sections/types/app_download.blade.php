{{-- The app in a phone, with this shop's own home on it, and the code to scan on a plate. The code is made by the same service the campaigns use, over the same address, so a poster
     and this page open the same thing. A picture the merchant gives takes the place of the phone. --}}
@php
    $appStyle = $s['style'] ?? 'split';
    $androidUrl = $appStores['android'] ?? null;
    $iosUrl = $appStores['ios'] ?? null;
    $qrSvg = ($s['qr'] ?? true) ? app(\App\Services\Analytics\Support\QrCode::class)->svg(url('/'), 132) : null;
@endphp
<div class="ml-getapp ml-getapp--{{ $appStyle }} ml-reveal" data-lk-scheme="dark">
    <div class="ml-getapp__copy">
        @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
        <h2>{{ $s['title'] ?: translate('get_the_app') }}</h2>
        @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
        @include('theme-sections.partials.app-figures')
        <div class="ml-getapp__ways">
            @if ($qrSvg)<div class="ml-getapp__qr"><x-lk.plate>{!! $qrSvg !!}</x-lk.plate><small>{{ translate('scan_it_with_the_camera_of_the_phone') }}</small></div>@endif
            @if ($androidUrl || $iosUrl)
                <div class="ml-getapp__badges">
                    @if ($iosUrl)<a href="{{ $iosUrl }}" target="_blank" rel="noopener"><img src="{{ theme_asset(path: 'public/assets/front-end/png/apple_app.png') }}" alt="{{ translate('App_Store') }}" width="149" height="50" loading="lazy"></a>@endif
                    @if ($androidUrl)<a href="{{ $androidUrl }}" target="_blank" rel="noopener"><img src="{{ theme_asset(path: 'public/assets/front-end/png/google_app.png') }}" alt="{{ translate('Google_Play') }}" width="149" height="50" loading="lazy"></a>@endif
                </div>
            @endif
        </div>
    </div>
    @if (!empty($s['image']))
        <div class="ml-getapp__art"><img src="{{ $s['image'] }}" alt="" width="440" height="640" loading="lazy" decoding="async"></div>
    @elseif ($appStyle !== 'strip')
        @include('theme-sections.partials.app-in-a-phone')
    @endif
</div>
