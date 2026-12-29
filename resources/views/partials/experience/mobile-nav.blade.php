@php
    $accountUrl = auth('customer')->check() ? route('my-account') : route('customer.auth.login');
    $tabs = [
        ['icon' => 'home', 'label' => translate('home'), 'url' => route('home'), 'active' => request()->routeIs('home')],
        ['icon' => 'grid', 'label' => translate('categories'), 'url' => route('categories'), 'active' => request()->routeIs('categories', 'category-products')],
        ['icon' => 'heart', 'label' => translate('wishlist'), 'url' => route('wishlists'), 'active' => request()->routeIs('wishlists')],
        ['icon' => 'bag', 'label' => translate('cart'), 'url' => route('shop-cart'), 'active' => request()->routeIs('shop-cart'), 'cart' => true],
        ['icon' => 'user', 'label' => translate('account'), 'url' => $accountUrl, 'active' => request()->is('my-account', 'user-*', 'account-*', 'customer/auth/*', 'loyalty', 'wallet', 'wallet-account', 'track-order*', 'refund-*', 'support-ticket/*', 'refer-earn', 'chat/*')],
    ];
@endphp
<nav class="lk-dock d-md-none" aria-label="{{ translate('main_menu') }}">
    <span class="lk-dock__pane" aria-hidden="true"></span>
    <span class="lk-dock__pill" aria-hidden="true"></span>
    @foreach ($tabs as $tab)
        <a href="{{ $tab['url'] }}" @class(['lk-dock__tab', 'is-active' => $tab['active']]) @if ($tab['active']) aria-current="page" @endif>
            <span class="lk-dock__icon">
                <i class="lk-i lk-i-{{ $tab['icon'] }}" aria-hidden="true"></i>
                @isset($tab['cart'])
                    <span class="lk-dock__count" data-lk-cart-count></span>
                @endisset
            </span>
            <span class="lk-dock__label">{{ $tab['label'] }}</span>
        </a>
    @endforeach
</nav>
