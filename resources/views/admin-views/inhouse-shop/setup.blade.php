@extends('layouts.admin.app')

@section('title', translate('what_a_basket_of_our_shop_needs'))

@section('content')
    @php($money = getCurrencySymbol(currencyCode: getCurrencyCode()))
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('what_a_basket_of_our_shop_needs')" :subtitle="translate('two_amounts_a_basket_passes_on_its_way_to_the_till')" />
        @include("admin-views.inhouse-shop._inhouse-shop-menu")

        @if ($minimumOrderAmountStatus || $freeDeliveryStatus)
            <form action="{{ route('admin.business-settings.inhouse-shop-setup') }}" method="POST"
                  enctype="multipart/form-data" class="k-fill form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate" data-k-fill>
                @csrf
                <div class="k-pane k-night k-stage k-fill__picture">
                    <div class="k-fill__line" aria-hidden="true">
                        <i class="k-fill__part is-below"></i><i class="k-fill__part is-paid"></i><i class="k-fill__part is-free"></i>
                        <span class="k-fill__basket"><x-k.scene name="bag_full" :height="96" /></span>
                    </div>
                    <ul class="k-fill__said">
                        @if ($minimumOrderAmountStatus)
                            <li class="is-below" hidden>{{ translate('too_small_to_be_ordered') }}<span>{{ translate('below_an_amount') }} <b class="k-num"></b> {{ $money }}</span></li>
                        @endif
                        <li class="is-any" hidden>{{ translate('every_basket_is_taken_and_the_customer_pays_its_delivery') }}</li>
                        <li class="is-paid">{{ translate('it_is_ordered_and_the_customer_pays_the_delivery') }}</li>
                        @if ($freeDeliveryStatus)
                            <li class="is-free" hidden>{{ translate('the_delivery_is_free') }}<span>{{ translate('from_an_amount_on') }} <b class="k-num"></b> {{ $money }}</span></li>
                        @endif
                    </ul>
                </div>
                <div class="k-pane k-sheet">
                    <x-k.part :title="translate('Order_Setup')">
                        <div class="k-fields k-part__fields">
                            @if ($minimumOrderAmountStatus)
                                <x-k.field :label="translate('minimum_order_amount')" for="minimum_order_amount" :hint="translate('set_a_certain_amount_below_that_customer_can_not_place_any_order')">
                                    <div class="k-unit">
                                        <input type="number" min="0" class="form-control" step="any"
                                               name="minimum_order_amount" id="minimum_order_amount"
                                               value="{{ usdToDefaultCurrency(amount: $minimumOrderAmount['value'] ?? 0) }}">
                                        <span class="k-unit__of">{{ $money }}</span>
                                    </div>
                                </x-k.field>
                            @endif
                            @if($freeDeliveryStatus)
                                <x-k.field :label="translate('free_Delivery_Over_Amount')" for="free_delivery_over_amount" :hint="translate('set_the_minimum_order_value_required_for_free_delivery')">
                                    <div class="k-unit">
                                        <input type="number" min="0" class="form-control" step="any"
                                               name="free_delivery_over_amount"
                                               id="free_delivery_over_amount"
                                               value="{{ usdToDefaultCurrency(amount: $freeDeliveryOverAmount['value'] ?? 0) }}">
                                        <span class="k-unit__of">{{ $money }}</span>
                                    </div>
                                </x-k.field>
                            @endif
                        </div>
                    </x-k.part>
                    <x-k.save>
                        <x-k.button type="reset">{{ translate('reset') }}</x-k.button>
                        <x-k.button type="submit" variant="primary">{{ translate('save_information') }}</x-k.button>
                    </x-k.save>
                </div>
            </form>
        @else
            <x-k.empty scene="bag_full" :title="translate('a_basket_of_any_size_is_taken_and_its_delivery_is_paid')" :text="translate('switch_on_the_smallest_order_or_the_free_delivery_in_the_order_settings_and_set_their_amounts_here')">
                <x-slot:action><x-k.button :href="route('admin.business-settings.order-settings.index')" variant="primary">{{ translate('order_settings') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @endif
    </div>
    @include("layouts.admin.partials.offcanvas._inhouse-shop-others-setup")
@endsection
