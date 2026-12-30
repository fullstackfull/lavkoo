{{-- Whose back room this is, and whether its door stands open: at the head of the menu of both houses of a shop. --}}
@php
    $shopLogo = $shop?->image_full_url;
    $hasALogoOfItsOwn = is_array($shopLogo) && ($shopLogo['status'] ?? 0) === 200 && !empty($shopLogo['path']);
    $nameOfTheShop = $shop?->name ?: translate('logo');
    // The arch beside a name cuts what stands in it, and the logo of the platform is not to be cut: a shop that gave no picture is drawn as a shop.
    $logo = match (true) {
        $hasALogoOfItsOwn => $shopLogo['path'],
        (bool) $shop?->name => getStorageImages(path: null, type: 'shop'),
        default => getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'own-logo'),
    };
    // The same question the page of the shop asks: closed by hand, away for its holiday, or open.
    $standsAs = match (true) {
        $shop?->temporary_close == 1 => 'closed',
        (bool) checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $shop) => 'holiday',
        default => 'open',
    };
    $standsAsWords = ['open' => translate('the_shop_is_open_now'), 'closed' => translate('the_shop_is_closed_now'), 'holiday' => translate('the_shop_is_on_holiday_now')];
@endphp
<div class="v2-shop-of-the-menu is-{{ $standsAs }}">
    <a class="v2-brand-logo" href="{{ $home }}" title="{{ $nameOfTheShop }}">
        <img src="{{ $logo }}" alt="{{ $shop?->name ? '' : $nameOfTheShop }}">
        @if ($shop?->name)<b><bdi>{{ $shop->name }}</bdi></b>@endif
    </a>
    <a class="v2-shop-lamp" href="{{ route('vendor.shop.index') }}">{{ $standsAsWords[$standsAs] }}</a>
</div>
