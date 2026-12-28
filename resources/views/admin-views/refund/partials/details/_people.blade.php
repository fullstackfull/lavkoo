{{-- Whom to ask about the parcel: the shop that sold it and whoever carries it. Expects $order. --}}
@php
    $isOfAVendor = $order?->seller_is == 'seller';
    $shop = $isOfAVendor
        ? ['name' => $order->seller?->shop->name ?? translate('no_data_found'), 'email' => $order->seller?->email, 'phone' => $order->seller?->phone]
        : ['name' => getInHouseShopConfig(key: 'name'), 'email' => getWebConfig(name:'company_email'), 'phone' => getInHouseShopConfig(key: 'contact')];
    $rider = $order->deliveryMan;
    $people = [[$isOfAVendor ? translate('vendor') : translate('the_shop'), 'store', $shop]];
    if ($rider) {
        $people[] = [translate('delivery_man'), 'bike', ['name' => $rider->f_name . ' ' . $rider->l_name, 'email' => $rider->email, 'phone' => $rider->phone]];
    }
@endphp
<section class="k-return__people" aria-label="{{ translate('whom_to_ask') }}">
    @foreach ($people as [$what, $icon, $who])
        <div class="k-return__one">
            <span class="k-return__mark" aria-hidden="true"><x-k.icon :name="$icon" :size="19" /></span>
            <p><small>{{ $what }}</small> <b><bdi>{{ $who['name'] }}</bdi></b></p>
            @if ($who['phone'])<a class="k-round" href="tel:{{ $who['phone'] }}" aria-label="{{ translate('phone_number') }}" data-k-tip="{{ $who['phone'] }}"><x-k.icon name="phone" :size="17" /></a>@endif
            @if ($who['email'])<a class="k-round" href="mailto:{{ $who['email'] }}" aria-label="{{ translate('email_address') }}" data-k-tip="{{ $who['email'] }}"><x-k.icon name="mail" :size="17" /></a>@endif
        </div>
    @endforeach
    @if (!$rider)
        <div class="k-return__one">
            <span class="k-return__mark" aria-hidden="true"><x-k.icon name="truck" :size="19" /></span>
            @if ($order->delivery_type)
                <p>
                    <small>{{ translate('delivery_company') }}</small> <b><bdi>{{ $order->delivery_service_name ?? translate('not_assign_yet') }}</bdi></b>
                    @if ($order->third_party_delivery_tracking_id)<span>{{ translate('track_ID') }}: <bdi class="k-num" dir="ltr">{{ $order->third_party_delivery_tracking_id }}</bdi></span>@endif
                </p>
            @else
                <p><small>{{ translate('delivery_man') }}</small> <b>{{ translate('no_delivery_man_assigned') }}</b></p>
            @endif
        </div>
    @endif
</section>
