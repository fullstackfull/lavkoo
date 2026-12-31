{{-- What lies in the basket of the shop, at the foot of a small shop. It is read from the basket in the head (areas/storefront.js) and leads to the same basket as everywhere. --}}
<aside @class(['lk-own-basket', 'is-beside-the-buying' => request()->routeIs('profile.shop.product')]) data-lk-own-basket aria-label="{{ translate('my_cart') }}" hidden>
    <span class="lk-own-basket__sign" aria-hidden="true"><x-lk.icon name="orders" size="20" /></span>
    <p><b>{{ translate('in_your_basket') }}: <bdi data-lk-own-count></bdi></b><bdi class="lk-own-basket__sum" data-lk-own-sum></bdi><small>{{ strtr(translate('your_order_is_with_the_shop'), [':shop' => $web_config['company_name']]) }}</small></p>
    <a class="lk-btn is-main" href="{{ route('shop-cart') }}">{{ translate('to_the_basket') }}</a>
</aside>
