{{-- The foot of a letter that no template of the panel writes: who to ask, and where else the shop is. --}}
@props(['shop' => null])
@use('App\Models\SocialMedia')
@use('App\Services\Notification\LetterBrand')
@use('App\Services\Notification\LetterLook')
@php
    $phone = getWebConfig(name: 'company_phone');
    $email = getWebConfig(name: 'company_email');
    $name = $shop ?? getWebConfig(name: 'company_name');
@endphp
<table {{ LetterLook::table() }}>
    <tr>
        <td align="center" bgcolor="#052a1c" {{ LetterLook::of(part: 'foot') }}>
            <div {{ LetterLook::of(part: 'foot-name') }}>{{ $name }}</div>
            <div>
                @if($phone)<a href="tel:{{ $phone }}" dir="ltr" {{ LetterLook::of(part: 'foot-link') }}>{{ $phone }}</a>@endif
                @if($phone && $email)&nbsp;&nbsp;@endif
                @if($email)<a href="mailto:{{ $email }}" dir="ltr" {{ LetterLook::of(part: 'foot-link') }}>{{ $email }}</a>@endif
            </div>
            <div {{ LetterLook::of(part: 'foot-marks') }}>
                @foreach(SocialMedia::where('active_status', 1)->get() as $media)
                    <a href="{{ $media['link'] }}" target="_blank" {{ LetterLook::of(part: 'foot-mark') }}><img src="{{ LetterBrand::social(name: $media['name']) }}" width="32" height="32" alt="{{ $media['name'] }}" {{ LetterLook::of(part: 'foot-picture') }}></a>
                @endforeach
            </div>
            {{ $slot }}
        </td>
    </tr>
</table>
