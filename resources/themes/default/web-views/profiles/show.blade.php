@extends('layouts.front-end.app')

@section('title', $robotsMetaContentData->meta_title)

@push('css_or_js')
    @if ($sharedPicture)<meta property="og:image" content="{{ $sharedPicture }}">@endif
    {!! $schema !!}
@endpush

@section('content')
    @php($design = $look['card'])
    @php($designOfAlike = $lookOfAlike['card'])
    <x-lk.area name="people" />
@isset($smallShop)
    <x-lk.area name="storefront" script />
@endisset
    <div class="container lk-people">
@empty($smallShop)
        <x-lk.trail :to="$listed ? [$listed['title'] => $listed['url'], $card['name'] => null] : [$card['name'] => null]" />
@else
        @include('web-views.profiles._storefront-search', ['at' => 'page'])
@endempty
@if (($smallShop['search'] ?? '') === '')

        <header class="lk-person is-{{ $design }}" data-pc-shape="{{ $look['shape'] }}" data-pc-ground="{{ $look['ground'] }}" data-pc-align="{{ $look['align'] }}"@if ($look['scale'] != 1) style="--pc-scale:{{ $look['scale'] }}"@endif>
            <div class="lk-person__said">
                @if ($card['type_name'])<p class="lk-person__kind">{{ $card['type_name'] }}</p>@endif
                <h1 class="lk-person__name"><bdi>{{ $card['name'] }}</bdi>&nbsp;@include('web-views.profiles._verified')</h1>
                @if ($card['headline'])<p class="lk-person__line"><bdi>{{ $card['headline'] }}</bdi></p>@endif
                @if ($card['followers'])<p class="lk-person__facts">{{ translate('followers') }}: {{ number_format($card['followers']) }}</p>@endif
                <div class="lk-person__do">
@isset($ownShop)
                    <a class="lk-btn is-main" href="{{ $ownShop }}"><x-lk.icon name="store" />{{ translate('visit_their_small_shop') }}</a>
@endisset
                    @if ($profile->shop)
                        <a class="lk-btn is-main" href="{{ route('vendor-shop', ['slug' => $profile->shop->slug]) }}"><x-lk.icon name="store" />{{ translate('see_the_goods_of_the_shop') }}</a>
                    @endif
                    @isset($follows)
                        <form method="POST" action="{{ route('profile.follow', $profile->id) }}">@csrf<button type="submit" name="follow" value="{{ $follows ? 0 : 1 }}" aria-pressed="{{ $follows ? 'true' : 'false' }}" @class(['lk-btn', 'is-main' => !$follows, 'is-quiet' => $follows])><x-lk.icon :name="$follows ? 'check' : 'plus'" />{{ $follows ? translate('they_are_among_whom_i_follow') : translate('follow') }}</button></form>
                    @endisset
                    @if ($card['video'])<a class="lk-btn is-quiet" href="{{ $card['video'] }}" target="_blank" rel="noopener nofollow"><x-lk.icon name="play" />{{ translate('watch_the_video') }}</a>@endif
                    @if ($shared)<button type="button" class="lk-btn is-quiet" data-lk-open="lk-person-share" aria-haspopup="dialog"><x-lk.icon name="external" />{{ translate('share') }}</button>@endif
                </div>
                @include('web-views.profiles._networks')
            </div>
            @include('web-views.profiles._picture', ['class' => 'lk-person__photo', 'width' => 430, 'height' => 500, 'early' => true])
        </header>

        @if (count($lists) > 1 && empty($smallShop))
            <nav class="lk-person__jump" aria-label="{{ translate('what_is_on_this_page') }}">
                @foreach ($lists as $list)<a class="lk-chip" href="#list-{{ $list->id }}"><bdi>{{ $list->heading() }}</bdi></a>@endforeach
            </nav>
        @endif

        @foreach ($lists as $list)
            <section class="lk-person__list" id="list-{{ $list->id }}" aria-labelledby="list-{{ $list->id }}-name">
                <h2 id="list-{{ $list->id }}-name"><bdi>{{ $list->heading() }}</bdi></h2>
                @if ($list->said('intro'))<p class="lk-person__intro" dir="auto">{{ $list->said('intro') }}</p>@endif
                <div class="lk-person__goods">
                    @foreach ($list->products as $product)
                        <div>
                            @if ($product->pivot->step)<p class="lk-person__step"><bdi>{{ $product->pivot->step }}</bdi></p>@endif
                            @include('web-views.partials._inline-single-product-without-eye', ['product' => $product])
                            @php($__beside = $beside->of($product))
                            @if ($__beside || $product->pivot->says)
                                <div class="lk-person__word">
                                    @if ($__beside)@include('web-views.profiles._beside', ['shown' => $__beside, 'product' => $product])@endif
                                    @if ($product->pivot->says)<blockquote class="lk-person__says" dir="auto">{{ $product->pivot->says }}</blockquote>@endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

@endif
@isset($goods)
        @include('web-views.profiles._storefront-goods')
@endisset
@if (($smallShop['search'] ?? '') === '')
        @if ($about)
            <section class="lk-person__about" aria-labelledby="lk-person-about">
                <h2 id="lk-person-about">{{ translate('a_word_about_them') }}</h2>
                <p dir="auto">{!! nl2br(e($about)) !!}</p>
            </section>
        @endif

@endif
        @if ($alike->isNotEmpty() && empty($smallShop))
            <section class="lk-person__alike" aria-labelledby="lk-person-alike">
                <h2 id="lk-person-alike">{{ translate('others_like_them') }}</h2>
                <div class="lk-people__all is-{{ $designOfAlike }}">
                    @foreach ($alike as $other)@include('web-views.profiles._card', ['card' => $other, 'look' => $lookOfAlike])@endforeach
                </div>
            </section>
        @endif
        @if ($lists->isNotEmpty())<p class="lk-person__sold">{{ translate('each_product_is_sold_and_sent_by_the_shop_named_on_it') }}</p>@endif
    </div>

    @if ($shared)
    <x-lk.window id="lk-person-share" kind="near" :title="translate('share')">
        @include('layouts.front-end.partials.modal._share-ways', ['link' => $shared])
        @if ($qr)<div class="lk-person__qr" role="img" aria-label="{{ translate('a_code_that_opens_this_page') }}">{!! $qr !!}</div>@endif
    </x-lk.window>
    @endif
@endsection
