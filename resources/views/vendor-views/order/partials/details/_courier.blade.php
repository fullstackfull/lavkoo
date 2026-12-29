{{-- Who carries the parcel. The choices stay the fields that public/assets/back-end/js/vendor/order.js reads and sends. Expects $order, $physicalProduct, $shippingAddress and $deliveryMen. --}}
<?php $disableDeliveryType = !$physicalProduct && $shippingAddress; ?>
@if($physicalProduct || $shippingAddress)
    <section class="k-order__courier" aria-labelledby="k-courier-title">
        <header>
            <h2 class="k-order__title" id="k-courier-title">{{ translate('who_carries_it') }}</h2>
            @if ($order->shipping_type == 'order_wise')
                <p class="k-note">{{translate('shipping_method')}}: <span dir="auto">{{$order->shipping ? $order->shipping->title : translate('no_shipping_method_selected')}}</span></p>
            @endif
        </header>
        @if($order?->shipping_responsibility == 'inhouse_shipping')
            <div class="k-order__link is-linked">
                <span class="k-order__ring"><x-k.icon name="store" :size="26" /></span>
                <span class="k-order__ring"><x-k.icon name="truck" :size="26" /></span>
                <div><b>{{ translate('the_platform_carries_it') }}</b></div>
            </div>
            <p class="k-order__nobody">{{ translate('This_order_was_placed_with_the_inhouse_shipping_method_and_must_be_delivered_using_the_shipping_option_selected_by_the_customer_during_checkout.') }}</p>
        @endif
        @if ($order?->shipping_responsibility == 'sellerwise_shipping')
            <div class="k-field">
                <x-k.choose for="choose_delivery_type" look="words" :label="translate('choose_delivery_type')">
                    <x-k.choice value="self_delivery">{{ translate('a_rider_of_ours') }}</x-k.choice>
                    <x-k.choice value="third_party_delivery">{{ translate('a_courier_company') }}</x-k.choice>
                </x-k.choose>
                <select name="delivery_type" id="choose_delivery_type" aria-label="{{ translate('choose_delivery_type') }}" {{ $order->order_status == 'delivered' || $disableDeliveryType || !$mayWork ? 'disabled' : '' }}>
                    <option value="0">{{translate('choose_delivery_type')}}</option>
                    <option value="self_delivery" {{$order->delivery_type=='self_delivery'?'selected':''}}>{{translate('by_self_delivery_man')}}</option>
                    <option value="third_party_delivery" {{$order->delivery_type=='third_party_delivery'?'selected':''}}>{{translate('by_third_party_delivery_service')}}</option>
                </select>
            </div>
            @if($disableDeliveryType)
                <p class="k-note">{{ translate('You cannot select delivery type as the order only contain digital product') }}</p>
            @endif
            @if(!$disableDeliveryType)
                @if (!$order->delivery_type)
                    <p class="k-order__nobody">{{ match ($order->order_status) {
                        'delivered' => translate('it_was_not_noted_who_delivered_it'),
                        'failed', 'returned' => translate('it_was_not_noted_who_carried_it'),
                        'canceled' => translate('nobody_was_chosen_to_carry_it'),
                        default => translate('nobody_carries_this_order_yet'),
                    } }}</p>
                @endif
                <div class="choose_delivery_man" id="choose_delivery_man">
                    <div @class(['k-order__link', 'is-linked' => isset($order->deliveryMan)])>
                        <span class="k-order__ring"><x-k.icon name="store" :size="26" /></span>
                        <span class="k-order__ring">
                            @if (isset($order->deliveryMan))<img src="{{getStorageImages(path:$order?->deliveryMan->image_full_url,type: 'backend-profile')}}" alt="">@else<x-k.icon name="user" :size="24" />@endif
                        </span>
                        <div>
                            @if (isset($order->deliveryMan))
                                <b dir="auto">{{ $order->deliveryMan?->f_name.' '.$order->deliveryMan?->l_name}}</b>
                                <a class="k-num" dir="ltr" href="tel:{{ $order->deliveryMan?->country_code . $order->deliveryMan?->phone }}">{{ $order->deliveryMan?->country_code . $order->deliveryMan?->phone }}</a>
                            @else
                                <b>{{translate('no_delivery_man_assigned')}}</b>
                            @endif
                        </div>
                    </div>
                    <select name="delivery_man_id" id="addDeliveryMan" class="k-is-spoken-for" tabindex="-1" aria-hidden="true" data-placeholder="{{ translate('Select_Deliveryman') }}" data-order-id="{{$order['id']}}" {{ $order->order_status == 'delivered' || !$mayWork ? 'disabled' : '' }}>
                        <option value="">{{ translate('Select_Deliveryman') }}</option>
                        @foreach($deliveryMen as $deliveryMan)
                            <option value="{{$deliveryMan['id']}}" {{$order['delivery_man_id']==$deliveryMan['id']?'selected':''}}>{{$deliveryMan['f_name'].' '.$deliveryMan['l_name']}}</option>
                        @endforeach
                    </select>
                    @if ($order->order_status != 'delivered' && $mayWork)
                        <button type="button" class="k-btn k-btn--{{ isset($order->deliveryMan) ? 'secondary' : 'primary' }}" data-toggle="modal" data-target="#k-riders">{{ translate(isset($order->deliveryMan) ? 'choose_another_rider' : 'Select_Deliveryman') }}</button>
                    @endif
                </div>
                @if (isset($order->deliveryMan))
                    <div class="choose_delivery_man k-order__terms">
                        <x-k.field :label="translate('delivery_man_incentive')" for="k-incentive" :hint="translate('encourage_your_deliveryman_by_giving_him_incentive').' '.translate('this_amount_will_be_count_as_vendor_expense')">
                            <div class="k-joined">
                                <div class="k-unit">
                                    <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" value="{{ orderAmount(order: $order, amount: $order->deliveryman_charge) }}" name="deliveryman_charge" id="k-incentive" data-order-id="{{$order['id']}}" class="form-control" {{$order['order_status']=='delivered' ? 'readonly':''}} required>
                                    <span class="k-unit__of">{{ orderCurrencySymbol(order: $order) }}</span>
                                </div>
                                @if ($mayWork)<button type="button" class="k-round {{$order['order_status']=='delivered' ? 'is-off deliveryman-charge-alert':'deliveryman-charge'}}" aria-label="{{translate('update')}}" data-k-tip="{{translate('update')}}"><x-k.icon name="check" :size="18" /></button>@endif
                            </div>
                        </x-k.field>
                        <x-k.field :label="translate('expected_delivery_date')" for="expected_delivery_date">
                            <input type="date" value="{{ $order->expected_delivery_date }}" data-order-id="{{$order['id']}}" name="expected_delivery_date" id="expected_delivery_date" class="form-control set-today-date-minimum" {{ $order->order_status == 'delivered' || !$mayWork ? 'disabled' : 'required' }}>
                        </x-k.field>
                    </div>
                @endif
                <div id="by_third_party_delivery_service_info">
                    <div @class(['k-order__link', 'is-linked' => $order->delivery_service_name])>
                        <span class="k-order__ring"><x-k.icon name="store" :size="26" /></span>
                        <span class="k-order__ring"><x-k.icon name="truck" :size="26" /></span>
                        <div>
                            <b dir="auto">{{$order->delivery_service_name ?? translate('not_assign_yet')}}</b>
                            @if ($order->third_party_delivery_tracking_id)<span>{{translate('track_ID')}}: <bdi class="k-num">{{$order->third_party_delivery_tracking_id}}</bdi></span>@endif
                        </div>
                    </div>
                    @if ($order->order_status != 'delivered' && $mayWork)
                        <button type="button" class="k-btn k-btn--secondary" data-toggle="modal" data-target="#third_party_delivery_service_modal">{{ translate($order->delivery_service_name ? 'change_the_shipment' : 'name_the_company') }}</button>
                    @endif
                </div>
            @endif
        @endif
    </section>
@endif
