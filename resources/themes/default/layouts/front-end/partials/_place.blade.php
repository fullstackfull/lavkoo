{{-- The window of the place, for every head that has a button to it. --}}
@inject('pagesOfTheWebsite', 'App\Services\Seo\PagesOfTheWebsite')
@php($supportTelephone ??= app(\App\Services\Storefront\MarketSupportTelephone::class)->shown())
@php($storefrontChoice ??= app(\App\Services\Storefront\StorefrontChoice::class))
@php($currency_model ??= getWebConfig(name: 'currency_model'))
@php($whatTheWindowAsks ??= translate($storefrontChoice->isOffered() ? 'where_do_you_shop' : ($currency_model == 'multi_currency' ? 'currency_and_language' : 'language_of_the_shop')))
@php($businessMode ??= getWebConfig(name: 'business_mode'))
@php($languages ??= array_filter(is_array($web_config['language']) ? $web_config['language'] : [], static fn ($language) => $language['status'] == 1))
<x-lk.window id="lk-place" kind="near" wide="420" :title="$whatTheWindowAsks">
    @if($storefrontChoice->isOffered())
        <div class="lk-place__shops" role="group" aria-label="{{ translate('store') }}">
            @foreach($storefrontChoice->offered() as $storefront)
                <form action="{{ route('storefront.choose') }}" method="post">
                    @csrf
                    <input type="hidden" name="storefront" value="{{ $storefront['country'] }}">
                    <button type="submit" class="lk-place__shop" @if ($storefront['chosen']) aria-current="true" @endif>
                        <img src="{{ \App\Services\Storefront\StorefrontChoice::flagOf(\App\Services\Storefront\StorefrontCountry::of($storefront['country'])) }}" alt="" width="26" height="26" loading="lazy"><span>{{ $storefront['name'] }}@if (($itsMoney = \App\Services\Storefront\StorefrontChoice::currencyOf($storefront['country'])) !== '')<small><bdi>{{ $itsMoney }}</bdi></small>@endif</span>
                    </button>
                </form>
            @endforeach
        </div>
        <p class="lk-place__kept">{{ translate('each_shop_has_its_own_prices_and_its_own_basket_what_you_put_in_this_one_stays_here') }}</p>
    @endif
    @if($currency_model=='multi_currency')
        <div class="lk-place__part">
            <h3>{{ translate('currency') }}</h3>
            <div class="lk-chips">
                {{-- getActiveCurrencies() is cached; CurrencyRepository busts it on any change. --}}
                @foreach (getActiveCurrencies() as $currency)
                    <button type="button" class="lk-chip get-currency-change-function" data-code="{{$currency['code']}}" aria-pressed="{{ $currency['code'] === session('currency_code') ? 'true' : 'false' }}">{{ $currency->name }}</button>
                @endforeach
            </div>
        </div>
    @endif
    <div class="lk-place__part">
        <h3>{{ translate('language_of_the_shop') }}</h3>
        <div class="lk-chips">
            @foreach($languages as $data)
                @php($__spoken = \App\Services\Localization\LanguageOfAFolder::of($data['code']))
                <x-lk.chip class="change-language" :href="$pagesOfTheWebsite->inLanguage(request: request(), language: $data['code'])" :on="$data['code'] == getDefaultLanguage()" data-action="{{ route('change-language') }}" data-language-code="{{ $data['code'] }}" lang="{{ $__spoken }}" hreflang="{{ $__spoken }}">{{ languageNameForItsReaders(code: $data['code'], name: $data['name']) }}</x-lk.chip>
            @endforeach
        </div>
    </div>
    <div class="lk-place__part is-ways">
        <a href="tel:{{ $supportTelephone }}"><x-lk.icon name="phone" /><span>{{ translate('call_us') }}<bdi dir="ltr">{{ $supportTelephone }}</bdi></span></a>
        @if ($businessMode == 'multi')
            @if(getWebConfig(name: 'seller_registration'))
                <a href="{{route('vendor.auth.registration.index')}}"><x-lk.icon name="store" /><span>{{ translate('become_a_vendor')}}</span></a>
                <a href="{{route('vendor.auth.login')}}"><x-lk.icon name="key" /><span>{{ translate('vendor_login')}}</span></a>
            @endif
        @endif
    </div>
</x-lk.window>
