@extends('layouts.front-end.app')

@section('title', translate('we_are_confirming_your_payment'))

@section('content')
    <x-lk.area name="buying" />
    <div class="container lk-buys lk-buys-end">
        @include('web-views.partials._payment-waits', ['openPayment' => $openPayment, 'level' => 1])
    </div>
@endsection

@push('script')
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/payment.js') }}"></script>
@endpush
