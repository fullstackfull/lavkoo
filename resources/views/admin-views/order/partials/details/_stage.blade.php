@use('App\Models\User')
{{-- Where the order is now, and the one thing to do next. Expects $order, $road (App\Services\Orders\FileOfAnOrder::road()), $shippingAddress, the neighbours and what may be edited. --}}
@php
    use App\Services\Storefront\StorefrontChoice;

    $names = [
        'pending' => translate('pending'), 'confirmed' => translate('confirmed'), 'processing' => translate('packaging'), 'out_for_delivery' => translate('out_for_delivery'),
        'delivered' => translate('delivered'), 'canceled' => translate('canceled'), 'failed' => translate('failed_to_deliver'), 'returned' => translate('returned'),
    ];
    $pictures = [
        'pending' => 'bag_full', 'confirmed' => 'parcel_open', 'processing' => 'parcel_pack', 'out_for_delivery' => 'van_drive', 'delivered' => 'door_open',
        'canceled' => 'candle_out', 'failed' => 'door', 'returned' => 'parcel',
    ];
    $steps = [
        'confirmed' => ['check', translate('confirm_the_order')], 'processing' => ['catalog', translate('start_packing')],
        'out_for_delivery' => ['truck', translate('hand_to_the_courier')], 'delivered' => ['check', translate('confirm_the_delivery')],
    ];
    $customer = $order->is_guest ? null : $order->customer;
    $isKnown = $customer && $customer->email !== User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT;
@endphp
<section class="k-pane k-night k-stage k-order__stage" data-k-cut="top-end" aria-label="{{ translate('Order') }} {{ $order['id'] }}">
    @if ($road['next'])
        <button type="button" class="k-order__next" data-k-status="{{ $road['next'] }}">
            <span class="k-order__next-words"><small>{{ translate('next_step') }}</small> <b>{{ $steps[$road['next']][1] }}</b></span>
            <span class="k-round k-round--large k-round--lamp" aria-hidden="true"><x-k.icon :name="$steps[$road['next']][0]" :size="22" /></span>
        </button>
    @else
        <a class="k-order__next" target="_blank" rel="noopener" href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}">
            <span class="k-order__next-words"><b>{{ translate('print_Invoice') }}</b></span>
            <span class="k-round k-round--large k-round--lamp" aria-hidden="true"><x-k.icon name="print" :size="21" /></span>
        </a>
    @endif

    <header class="k-order__head">
        <div class="k-order__name">
            <h1><small>{{ translate('Order') }}</small> <span class="k-num" dir="ltr">{{ $order['id'] }}</span></h1>
            <nav class="k-order__beside" aria-label="{{ translate('other_orders') }}">
                <a @class(['k-round', 'is-off' => !$previousOrder]) @if ($previousOrder) href="{{ route('admin.orders.details', [$previousOrder['id']]) }}" @else aria-disabled="true" @endif aria-label="{{ translate('previous') }}" data-k-tip="{{ translate('previous') }}"><x-k.icon name="chevron-start" :size="18" directional /></a>
                <a @class(['k-round', 'is-off' => !$nextOrder]) @if ($nextOrder) href="{{ route('admin.orders.details', [$nextOrder['id']]) }}" @else aria-disabled="true" @endif aria-label="{{ translate('next') }}" data-k-tip="{{ translate('next') }}"><x-k.icon name="chevron-end" :size="18" directional /></a>
            </nav>
        </div>
        <p class="k-order__when">
            <time datetime="{{ $order['created_at'] }}">{{ dateForItsReaders($order['created_at'], 'l j F Y, g:i A') }}</time>
            @if (StorefrontChoice::isTold(country: $order['storefront_country']))<x-k.badge :dot="false">{{ StorefrontChoice::nameOf(country: $order['storefront_country']) }}</x-k.badge>@endif
            @if ($order?->edited_status == 1)<x-k.badge tone="accent" :dot="false">{{ translate('Edited') }}</x-k.badge>@endif
        </p>
    </header>

    <div class="k-order__buyer">
        @if(!$order->is_guest && $order->customer)
            <a class="k-order__face" href="{{ route('admin.customer.view', ['user_id' => $order->customer['id']]) }}" target="_blank" tabindex="-1" aria-hidden="true">
                <img src="{{ getStorageImages(path: $order->customer->image_full_url , type: 'backend-basic') }}" alt="" width="46" height="46">
            </a>
            <div>
                <a class="k-order__who" href="{{ route('admin.customer.view', ['user_id' => $order->customer['id']]) }}" target="_blank" dir="auto">{{ nameForItsReaders($order->customer['f_name'].' '.$order->customer['l_name']) }}</a>
                @if($order?->customer?->email !== User::EMAIL_OF_THE_TILLS_OWN_ACCOUNT)
                    <span class="k-order__known">{{ translate('orders') }}: <b class="k-num">{{ $orderCount }}</b></span>
                @endif
            </div>
            @if ($isKnown)
                <a class="k-round" href="tel:{{ $order->customer['phone'] }}" aria-label="{{ translate('Phone') }} {{ $order->customer['phone'] }}" data-k-tip="{{ $order->customer['phone'] }}"><x-k.icon name="phone" :size="18" /></a>
                <a class="k-round" href="mailto:{{ $order->customer['email'] }}" aria-label="{{ translate('email') }} {{ $order->customer['email'] }}" data-k-tip="{{ $order->customer['email'] }}"><x-k.icon name="mail" :size="18" /></a>
            @endif
        @else
            <span class="k-order__face"><x-k.icon name="user" :size="22" /></span>
            <div>
                <span class="k-order__who" dir="auto">{{ ($shippingAddress->contact_person_name ?? null) ?: translate($order->is_guest ? 'guest_customer' : 'no_customer_found') }}</span>
                @if ($order->is_guest)<span class="k-order__known">{{ translate('guest_customer') }}</span>@endif
            </div>
        @endif
    </div>

    <div class="k-order__tools">
        @if ($order->verificationImages && count($order->verificationImages)>0 && $order->verification_status ==1)
            <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#order_verification_modal"><x-k.icon name="shield-check" :size="17" /> {{ translate('order_verification') }}</button>
        @endif
        @if($isOrderEditable['status'] === true)
            <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#confirm-edit-order-modal"><x-k.icon name="edit" :size="17" /> {{ translate('Edit_Products') }}</button>
        @else
            <button type="button" class="k-btn k-btn--secondary is-off" data-k-tip="{{ $isOrderEditable['message'] }}" aria-disabled="true"><x-k.icon name="edit" :size="17" /> {{ translate('Edit_Products') }}</button>
        @endif
        @if ($road['next'])
            <a class="k-btn k-btn--secondary" target="_blank" rel="noopener" href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}"><x-k.icon name="print" :size="17" /> {{ translate('print_Invoice') }}</a>
        @endif
        <label class="k-order__status">
            <span class="visually-hidden">{{translate('change_order_status')}}</span>
            <select name="order_status" id="order_status" class="status k-pick" data-id="{{$order['id']}}" data-k-tip="{{translate('change_order_status')}}">
                <option value="pending" {{$order->order_status == 'pending'?'selected':''}}>{{ $names['pending'] }}</option>
                <option value="confirmed" {{$order->order_status == 'confirmed'?'selected':''}}>{{ $names['confirmed'] }}</option>
                <option value="processing" {{$order->order_status == 'processing'?'selected':''}}>{{ $names['processing'] }}</option>
                <option value="out_for_delivery" {{$order->order_status == 'out_for_delivery'?'selected':''}}>{{ $names['out_for_delivery'] }}</option>
                <option value="delivered" {{$order->order_status == 'delivered'?'selected':''}}>{{ $names['delivered'] }}</option>
                <option value="returned" {{$order->order_status == 'returned'?'selected':''}}>{{ $names['returned'] }}</option>
                <option value="failed" {{$order->order_status == 'failed'?'selected':''}}>{{ $names['failed'] }}</option>
                <option value="canceled" {{$order->order_status == 'canceled'?'selected':''}}>{{ $names['canceled'] }}</option>
            </select>
        </label>
    </div>

    <div class="k-journey k-order__way">
        <div @class(['k-road', 'has-left' => $road['isOffTheRoad']]) data-k-road data-k-road-at="{{ $road['at'] }}" style="--k-stops:{{ count($road['stops']) }}">
            <ol class="k-road__stops">
                @foreach ($road['stops'] as $stop)
                    <li class="k-road__stop k-order__stop is-{{ $stop['state'] }}" @if ($stop['state'] === 'here') aria-current="step" @endif>
                        @if ($loop->index === $road['at'])
                            <x-k.scene :name="$pictures[$road['isOffTheRoad'] ? $order['order_status'] : $stop['key']]" :height="78" class="k-order__parcel" />
                        @endif
                        <i class="k-road__mark" aria-hidden="true"></i>
                        <span class="k-order__stop-said">
                            <b>{{ $names[$stop['key']] }}</b>
                            @if ($stop['when'])<time datetime="{{ $stop['when'] }}"><span>{{ dateForItsReaders($stop['when'], 'j F') }}</span> <span>{{ dateForItsReaders($stop['when'], 'g:i A') }}</span></time>@endif
                            @if ($stop['by'])<small dir="auto">{{ $stop['by'] }}</small>@endif
                        </span>
                    </li>
                @endforeach
            </ol>
            <ul class="k-road__exits">
                @foreach ($road['exits'] as $exit)
                    <li class="k-road__exit" data-after="{{ $exit['after'] }}" style="--k-after:{{ $exit['after'] }}">
                        <i class="k-road__mark" aria-hidden="true"></i>
                        @if ($exit['isAt'])
                            <strong aria-current="step">{{ $names[$exit['key']] }} @if ($exit['when'])<time datetime="{{ $exit['when'] }}">{{ dateForItsReaders($exit['when'], 'j M, g:i A') }}</time>@endif</strong>
                        @else
                            <button type="button" data-k-status="{{ $exit['key'] }}">{{ $names[$exit['key']] }}</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
