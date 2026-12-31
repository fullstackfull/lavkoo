@extends('layouts.front-end.app')

@section('title', translate('give_it_back'))

@section('content')
    <x-lk.area name="orders" script />
    <div class="container py-2 py-md-4 lk-orders-page">
        <div class="row">
            @include('web-views.partials._profile-aside')
            <section class="col-lg-9">
                @php($product = $order_details->product)
                @php($refundDetailsSummery = \App\Utils\OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $order_details['id']))
                <x-lk.trail :to="[translate('My_Order') => route('account-oder'), translate('order') . ' #' . $order_details->order_id => route('account-order-details', ['id' => $order_details->order_id]), translate('give_it_back') => null]" />
                <x-lk.page-head :title="translate('give_it_back')" :text="translate('tell_the_shop_what_is_wrong_and_see_what_you_get_back')" />
                <form action="{{ route('refund-store') }}" method="post" enctype="multipart/form-data" class="lk-pane lk-gives-back form-advance-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                    @csrf
                    <input type="hidden" name="order_details_id" value="{{ $order_details->id }}">
                    <input type="hidden" name="amount" value="{{ $refundDetailsSummery['total_refundable_amount'] }}">
                    <div class="lk-giveback">@include('web-views.users-profile.orders._giveback', ['id' => $order_details->id])</div>
                    <div class="lk-giveback__send"><button type="submit" class="lk-btn is-main">{{ translate('send_request') }}</button></div>
                </form>
            </section>
        </div>
    </div>
@endsection
