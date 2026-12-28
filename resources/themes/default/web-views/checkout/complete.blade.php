@extends('layouts.front-end.app')

@section('title', translate('order_Complete'))

@section('content')
    <x-lk.area name="buying" />
    <div class="container lk-buys lk-buys-end">
        @if (auth('customer')->check() || session('guest_id'))
            @if (isset($order_ids) && count($order_ids) > 0)
                @include('web-views.partials._order-is-placed', ['numbers' => $order_ids, 'isNewCustomer' => $isNewCustomerInSession ?? false])
            @else
                {{-- The payment is through and the order is still being written. --}}
                <div class="lk-placed">
                    <x-lk.scene name="hourglass" :height="150" early />
                    <h1 class="lk-placed__title">{{ isset($isNewCustomerInSession) && $isNewCustomerInSession ? translate('Order_Placed_&_Account_Created_Successfully') : translate('your_order_is_being_processed_and_will_be_completed.') }}</h1>
                    <p class="lk-placed__text">{{ translate('You_will_receive_an_email_confirmation_when_your_order_is_placed.') }}</p>
                    <div class="lk-placed__do">
                        <x-lk.button kind="main" wide :href="route('track-order.index')">{{ translate('follow_the_order') }}</x-lk.button>
                        <x-lk.button kind="text" :href="route('home')">{{ translate('continue_Shopping') }}</x-lk.button>
                    </div>
                </div>
            @endif
        @else
            <x-lk.empty scene="bag_empty" level="1" :title="translate('there_is_no_order_to_show_here')" :text="translate('look_for_it_with_its_number_and_your_telephone')">
                <x-lk.button kind="main" :href="route('track-order.index')">{{ translate('follow_the_order') }}</x-lk.button>
            </x-lk.empty>
        @endif
    </div>
@endsection
