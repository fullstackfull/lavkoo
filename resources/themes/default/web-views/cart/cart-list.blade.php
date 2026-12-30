@extends('layouts.front-end.app')

@section('title', translate('My_Shopping_Cart'))

@section('content')
    <x-lk.area name="buying" />
    <div class="container lk-buys" id="cart-summary">
        @include(VIEW_FILE_NAMES['products_cart_details_partials'])
    </div>

    <span id="get-cart-select-cart-items" data-route="{{ route('cart.select-cart-items') }}"></span>
@endsection

@push('script')
    <script>
        cartQuantityInitialize();
    </script>
@endpush
