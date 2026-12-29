@extends('layouts.front-end.app')

@section('title', translate('how_far_your_return_came') . ' #' . $order->id)

@section('content')
    <x-lk.area name="orders" />
    <div class="container py-2 py-md-4 lk-orders-page">
        <div class="row">
            @include('web-views.partials._profile-aside')
            <section class="col-lg-9">
                <x-lk.trail :to="[translate('My_Order') => route('account-oder'), translate('order') . ' #' . $order->id => route('account-order-details', ['id' => $order->id]), translate('how_far_your_return_came') => null]" />
                <x-lk.page-head :title="translate('how_far_your_return_came')" />
                @include('web-views.users-profile.refund-details')
            </section>
        </div>
    </div>
@endsection
