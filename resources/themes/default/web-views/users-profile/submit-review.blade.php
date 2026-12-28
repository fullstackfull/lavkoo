@extends('layouts.front-end.app')

@section('title', translate('submit_a_review'))

@section('content')
    <x-lk.area name="orders" />
    <div class="container py-2 py-md-4 lk-orders-page">
        <div class="row">
            @include('web-views.partials._profile-aside')
            <section class="col-lg-9">
                <x-lk.trail :to="[translate('My_Order') => route('account-oder'), translate('order') . ' #' . $order_details->order_id => route('account-order-details', ['id' => $order_details->order_id]), translate('reviews') => null]" />
                <x-lk.page-head :title="translate('submit_a_review')" />
                <div class="lk-pane lk-rating-page">
                    @include('layouts.front-end.partials.modal._review-form', ['id' => $order_details->id])
                    <a href="{{ URL::previous() }}" class="lk-btn is-text">{{translate('back')}}</a>
                </div>
            </section>
        </div>
    </div>
@endsection
