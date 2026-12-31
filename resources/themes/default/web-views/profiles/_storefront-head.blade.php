{{-- The head of a small shop: whose it is, its ways and its search, the light and the basket of the shop, and the way out. $smallShop comes from `ProfileStorefront::frame()`. --}}
@php($card = $smallShop['card'])
@php($beginsAtNight = trim($__env->yieldPushContent('begins_at_night')) !== '')
<header class="rtl">
    <div class="lk-top navbar-sticky lk-own-head" @if ($beginsAtNight) data-lk-scheme="dark" data-lk-over @endif>
        <span class="lk-top__glass" aria-hidden="true"></span>
        <div class="lk-top__row">
            <a class="lk-own-head__who" href="{{ $smallShop['home'] }}">
                @include('web-views.profiles._picture', ['class' => 'lk-own-head__face', 'width' => 46, 'height' => 46, 'early' => true])
                <span><b><bdi>{{ $card['name'] }}</bdi></b><small>{{ translate('small_shop_inside') }} <bdi>{{ $web_config['company_name'] }}</bdi></small></span>
            </a>
            @include('web-views.profiles._storefront-search', ['at' => 'head'])
            <div class="lk-top__tools navbar-toolbar">
                <button type="button" class="lk-top__tool" data-lk-open="lk-place" aria-haspopup="dialog" aria-label="{{ translate('language_of_the_shop') }}" data-lk-tip="{{ translate('language_of_the_shop') }}"><x-lk.icon name="globe" size="21" /></button>
                @if ($__experience['appearance']['allow_toggle'] ?? false)
                    @include('partials.experience.mode-toggle')
                @endif
                <div id="cart_items">
                    @include('layouts.front-end.partials._cart')
                </div>
            </div>
        </div>
        <div class="lk-own-head__ways">
            <nav aria-label="{{ translate('main_menu') }}">
                <a href="{{ $smallShop['home'] }}" @if (request()->url() === $smallShop['home'] && $smallShop['search'] === '') aria-current="page" @endif>{{ translate('home') }}</a>
                @foreach ($smallShop['lists'] as $list)<a href="{{ $list['url'] }}"><bdi>{{ $list['name'] }}</bdi></a>@endforeach
                @if ($smallShop['about'])<a href="{{ $smallShop['about'] }}">{{ translate('a_word_about_them') }}</a>@endif
            </nav>
            <form method="POST" action="{{ route('profile.shop.leave') }}">
                @csrf
                <input type="hidden" name="to" value="home">
                <button type="submit"><x-lk.icon name="store" size="18" /><span>{{ translate('to_the_whole_shop') }}</span></button>
            </form>
        </div>
    </div>
</header>
@include('layouts.front-end.partials._place')
