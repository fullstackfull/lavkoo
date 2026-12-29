@extends('layouts.front-end.app')

@section('title', translate('track_order') . ' #' . $orderDetails->id)

@section('content')
    <x-lk.area name="orders" />
    <div class="container py-2 py-md-4 lk-orders-page">
        <div class="row">
            @include('web-views.partials._profile-aside')
            <section class="col-lg-9">
                @include('web-views.users-profile.account-details.partial',['order'=>$orderDetails])
                {{-- What a rider carries has a road and a code to say, wherever it was sold. --}}
                @if($orderDetails->order_type == 'POS' && !$orderDetails->delivery_man_id)
                    @include('web-views.users-profile.orders._counter', ['order' => $orderDetails])
                @else
                    @push('beside-the-road')
                        @include('web-views.partials._fulfillment-shipments', ['orderId' => $orderDetails->id])
                        @include('web-views.users-profile.orders._label', ['order' => $orderDetails])
                    @endpush
                    @include('web-views.users-profile.orders._follow', [
                        'order' => $orderDetails,
                        'road' => \App\Services\Storefront\OrderOnItsRoad::withItsTimes(order: $orderDetails, isOnlyDigital: $isOrderOnlyDigital),
                        'ways' => array_filter([
                            translate('order_summary') => route('account-order-details', ['id' => $orderDetails->id]),
                            translate('write_to_the_courier') => $orderDetails->delivery_type == 'self_delivery' && $orderDetails->delivery_man_id && !$isOrderOnlyDigital ? route('account-order-details-delivery-man-info', ['id' => $orderDetails->id]) : null,
                        ]),
                    ])
                @endif
            </section>
        </div>
    </div>
@endsection
