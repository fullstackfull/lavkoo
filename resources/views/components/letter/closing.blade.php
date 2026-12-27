@props(['shop' => null])
@use('App\Models\SocialMedia')
@use('App\Services\Notification\LetterBrand')
@php
    $phone = getWebConfig(name: 'company_phone');
    $email = getWebConfig(name: 'company_email');
    $name = $shop ?? getWebConfig(name: 'company_name');
@endphp
<div class="lk-mail-foot">
    <div class="lk-mail-foot-name">{{ $name }}</div>
    {{ $slot }}
    <div class="lk-mail-contact">
        @if($phone)<a href="tel:{{ $phone }}" dir="ltr">{{ $phone }}</a>@endif
        @if($email)<a href="mailto:{{ $email }}" dir="ltr">{{ $email }}</a>@endif
    </div>
    <div class="lk-mail-social">
        @foreach(SocialMedia::where('active_status', 1)->get() as $media)
            <a href="{{ $media['link'] }}" target="_blank"><img src="{{ LetterBrand::social(name: $media['name']) }}" width="32" height="32" alt="{{ $media['name'] }}"></a>
        @endforeach
    </div>
</div>
