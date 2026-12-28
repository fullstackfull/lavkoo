@extends('layouts.front-end.app')

@section('title', translate('account'))

@section('content')
    <x-lk.area name="account" script />
    <div class="container lk-hall">
        <x-lk.page-head :title="translate('account')" />
        <div class="lk-hall__grid">
            <div class="lk-hall__me">
                @include('web-views.partials._account-who')
                @if ($orderOnItsWay)
                    <a class="lk-pane lk-hall__road" href="{{ route('track-order.order-wise-result-view', ['order_id' => $orderOnItsWay->id]) }}">
                        <span>
                            <strong>{{ match ($orderOnItsWay['order_status']) {
                                'pending' => translate('the_shop_has_your_order'),
                                'confirmed' => translate('the_shop_said_yes_to_your_order'),
                                'processing' => translate('the_shop_is_packing_your_order'),
                                default => translate('your_order_is_on_its_way_to_you'),
                            } }}</strong>
                            <small>{{ translate('order') }} <bdi dir="ltr">#{{ $orderOnItsWay->id }}</bdi></small>
                            <em>{{ translate('track_order') }}</em>
                        </span>
                        <x-lk.scene :name="in_array($orderOnItsWay['order_status'], ['pending', 'confirmed', 'processing']) ? 'parcel_open' : 'van'" :height="104" early />
                    </a>
                @endif
            </div>
            <div class="lk-hall__rooms">
                @include('web-views.partials._account-doors', ['roomy' => true])
                <div class="lk-hall__leave">
                    <x-lk.button kind="line" icon="power" :href="route('customer.auth.logout')">{{ translate('logout') }}</x-lk.button>
                    <x-lk.button kind="text" class="customer-account-delete-by-route" :data-route="route('account-delete', [auth('customer')->id()])" :data-message="translate('your_account_and_what_is_in_it_go_for_good')">{{ translate('delete_account') }}</x-lk.button>
                </div>
            </div>
        </div>
    </div>
@endsection
