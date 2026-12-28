{{-- Who this account belongs to, and what it holds. --}}
@php
    $person = auth('customer')->user();
    $holds = app(\App\Services\Storefront\AccountAtAGlance::class)->of(customer: $person);
    $portrait = $person->image_full_url;
    $name = trim($person['f_name'] . ' ' . $person['l_name']);
@endphp
<div class="lk-self" data-lk-scheme="dark">
    <a class="lk-self__who" href="{{ route('user-account') }}">
        <span class="lk-self__niche">
            @if (($portrait['status'] ?? 404) == 200)
                <img src="{{ getStorageImages(path: $portrait, type: 'avatar') }}" alt="" width="84" height="104">
            @else
                <b aria-hidden="true">@if ($name !== ''){{ mb_substr($name, 0, 1) }}@else<x-lk.icon name="user" size="30" />@endif</b>
            @endif
        </span>
        <span class="lk-self__said">
            <strong dir="auto">{{ $name }}</strong>
            <bdi>{{ $person['email'] ?: $person['phone'] }}</bdi>
            @if ($person['created_at'])<small>{{ translate('with_us_since') }} {{ dateForItsReaders(date: $person['created_at'], format: 'M Y') }}</small>@endif
        </span>
        <span class="lk-self__edit" data-lk-tip="{{ translate('edit_profile') }}"><x-lk.icon name="edit" size="18" :label="translate('edit_profile')" /></span>
    </a>
    @if ($holds['wallet'] !== null || $holds['points'] !== null)
        <div class="lk-self__holds">
            @if ($holds['wallet'] !== null)
                <a href="{{ route('wallet') }}"><span>{{ translate('my_wallet') }}</span><x-lk.price :now="webCurrencyConverter(amount: $holds['wallet'])" /></a>
            @endif
            @if ($holds['points'] !== null)
                <a href="{{ route('loyalty') }}"><span>{{ translate('my_points') }}</span><b><bdi dir="ltr">{{ number_format($holds['points']) }}</bdi></b></a>
            @endif
        </div>
    @endif
</div>
