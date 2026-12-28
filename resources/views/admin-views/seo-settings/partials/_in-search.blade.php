{{-- One page of the shop as somebody who searches finds it. What is missing leaves its place open. $title and $text are what stands there now; $ids name the places a script writes into, $mirrors the fields they follow. --}}
@php
    $mirrors ??= [];
    $ids ??= [];
    $address = preg_replace('~^https?://~', '', $address ?? url('/'));
    $steps = array_filter(explode('/', urldecode($address)), static fn (string $step): bool => $step !== '');
@endphp
<article class="k-in-search">
    <p class="k-in-search__from">
        <img src="{{ getStorageImages(path: getWebConfig(name: 'company_fav_icon'), type: 'backend-logo') }}" alt="">
        <span><b>{{ getWebConfig(name: 'company_name') }}</b><bdi dir="ltr">{{ implode(' › ', $steps) }}</bdi></span>
    </p>
    <h3 class="k-in-search__title" dir="auto" @isset($ids['title']) id="{{ $ids['title'] }}" @endisset @isset($mirrors['title']) data-k-mirror="{{ $mirrors['title'] }}" data-k-empty="{{ $title }}" @endisset>{{ $title }}</h3>
    @if ($text || $mirrors || $ids)
        <p class="k-in-search__text" dir="auto" @isset($ids['text']) id="{{ $ids['text'] }}" @endisset @isset($mirrors['text']) data-k-mirror="{{ $mirrors['text'] }}" data-k-empty="{{ $text }}" @endisset>{{ $text }}</p>
    @else
        <p class="k-in-search__open"><i></i><i></i><span class="visually-hidden">{{ translate('it_has_no_description') }}</span></p>
    @endif
</article>
