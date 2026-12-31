{{-- The head of the file of an order, which its five pages have in common: which order, where it stands, what can be asked for, and the way between the pages. --}}
<?php
    $isOrderOnlyDigital = true;
    if($order->details) {
        foreach ($order->details as $detail) {
            $product = json_decode($detail->product_details);
            if (isset($product->product_type) && $product->product_type == 'physical') {
                $isOrderOnlyDigital = false;
            }
        }
    }
    use Carbon\Carbon;
    $isEligibleForRefundButtonShow = 0;
    $daysOfTheShop = getWebConfig(name: 'refund_day_limit');
    $current = Carbon::now();
    foreach ($order->details as $key => $detail) {
        $product = $detail?->productAllStatus ?? json_decode($detail->product_details, true);
        if ($product) {
            $refund_day_limit = \App\Services\Refund\WhenACustomerMayAskForARefund::daysOf(line: $detail, daysOfTheShop: $daysOfTheShop);
            $length = $detail?->refund_started_at?->diffInDays($current);
            if ($order->order_type == 'default_type' && $order->order_status == 'delivered') {
                if ($detail->refund_request != 0) {
                    $isEligibleForRefundButtonShow++;
                }
                if ($refund_day_limit > 0 && !is_null($length) && $length <= $refund_day_limit && $detail->refund_request == 0) {
                    $isEligibleForRefundButtonShow++;
                }
            }
        }
    }
?>

<x-lk.trail :to="[translate('My_Order') => route('account-oder'), translate('order') . ' #' . $order->id => null]" />
<header class="lk-file">
    <div>
        <h1 class="lk-file__title">{{translate('order')}} <bdi>#{{$order->id}}</bdi></h1>
        <p class="lk-file__facts">
            @include('web-views.users-profile.orders._state')
            <time datetime="{{ $order['created_at'] }}">{{ dateForItsReaders(date: $order['created_at'], format: 'j F Y, g:i A') }}</time>
            @if($order['edited_status'] == 1)
                <span>{{ translate('the_shop_changed_this_order') }}</span>
            @endif
        </p>
    </div>
    <div class="lk-file__do">
        @if($isEligibleForRefundButtonShow > 0)
            <x-lk.button kind="line" small icon="undo" data-toggle="modal" data-target="#refund_request">{{ translate('return_an_item') }}</x-lk.button>
        @endif
        <x-lk.button kind="round" icon="download" class="lk-order__invoice" :label="translate('download_invoice')" :href="route('generate-invoice',[$order->id])" />
    </div>
</header>

<x-lk.tabs class="order-details-nav lk-file__pages" :label="translate('order_Details')">
    <a href="{{ route('account-order-details', ['id'=>$order->id]) }}" @if (Request::is('account-order-details')) class="active" aria-current="page" @endif>{{translate('order_summary')}}</a>
    @if($order->order_type != 'POS')
        <a href="{{ route('track-order.order-wise-result-view',['order_id'=>$order['id']])}}" @if (Request::is('track-order/order-wise-result-view*')) class="active" aria-current="page" @endif>{{translate('track_order')}}</a>
    @endif
    <a href="{{ route('account-order-details-vendor-info', ['id'=>$order->id]) }}" @if (Request::is('account-order-details-vendor-info')) class="active" aria-current="page" @endif>{{translate('the_shop')}}</a>
    @if($order->order_type != 'POS')
        @if(!$isOrderOnlyDigital)
            <a href="{{ route('account-order-details-delivery-man-info', ['id'=>$order->id]) }}" @if (Request::is('account-order-details-delivery-man-info')) class="active" aria-current="page" @endif>{{ translate('delivery_man_info') }}</a>
        @endif
        <a href="{{ route('account-order-details-reviews', ['id'=>$order->id]) }}" @if (Request::is('account-order-details-reviews')) class="active" aria-current="page" @endif>{{translate('reviews')}}</a>
    @endif
</x-lk.tabs>

<div class="modal fade" id="refund_details_modal" data-not-there="{{ translate('the_shop_keeps_no_request_for_this_item') }}" data-went-wrong="{{ translate('something_went_wrong') }}" tabindex="-1" aria-labelledby="refund_details_title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="lk-window__head">
                <h2 class="lk-window__title" id="refund_details_title">{{translate('refund_details')}}</h2>
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            </div>
            <div class="lk-window__body" id="refund_details_field"></div>
        </div>
    </div>
</div>

@include("web-views.partials._refund-request-list-modal", ['order' => $order])

@foreach ($order->details as $key=>$detail)
    @php($product = $detail?->productAllStatus ?? json_decode($detail->product_details, true))
    @if($product)
        @include('layouts.front-end.partials.modal._review',['id'=>$detail->id,'order_details'=>$detail])
        @if (app(\App\Services\Refund\PiecesOfALine::class)->left($detail) > 0)
            @include('layouts.front-end.partials.modal._refund',['id'=>$detail->id, 'order_details'=>$detail,'order'=>$order,'product'=>$product])
        @endif
    @endif
@endforeach
