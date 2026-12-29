@extends('layouts.vendor.app')

@section('title', translate('change_this_delivery'))

@section('content')
    <x-k.area name="shop-self" />
    <x-k.area name="shop-day" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('change_this_delivery')" :subtitle="$shippingMethod['title']" :back="route('vendor.business-settings.shipping-method.index')" :backLabel="translate('shipping_methods')" />
        <form action="{{route('vendor.business-settings.shipping-method.update',[$shippingMethod['id']])}}" method="post" class="k-pane k-way-of" data-k-bench>
            @csrf
            <div class="k-way-of__seen" aria-hidden="true">
                <x-k.scene name="van" :height="120" />
                <div class="k-tag"><b data-k-mirror="title" dir="auto">{{ $shippingMethod['title'] }}</b><span data-k-mirror="duration" dir="auto">{{ $shippingMethod['duration'] }}</span>
                    <strong @class(['k-tag__typed', 'is-unit-last' => getWebConfig('currency_symbol_position') !== 'left']) dir="ltr"><small>{{ getCurrencySymbol(currencyCode: getCurrencyCode(type: 'default')) }}</small><span data-k-mirror="cost"></span></strong></div>
            </div>
            <div class="k-way-of__asks">
                @include('vendor-views.shipping-method._fields', ['method' => $shippingMethod])
                <x-k.button type="submit" variant="primary">{{ translate('save_Changes') }}</x-k.button>
            </div>
        </form>
    </div>
@endsection
