@extends('layouts.admin.app')

@section('title', translate('refund_details'))

@php
    use App\Services\Refund\RoadOfRefunds;
    use App\Services\Storefront\StorefrontChoice;
    use App\Utils\OrderManager;

    $road = app(RoadOfRefunds::class)->of(refund: $refund);
    $refundDetailsSummery = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund->orderDetails['id']);
    $falls = RoadOfRefunds::falls(summary: $refundDetailsSummery, quantity: $refund->orderDetails->qty);
    $states = [
        'pending' => ['warning', translate('pending')], 'approved' => ['info', translate('approved')],
        'refunded' => ['success', translate('refunded')], 'rejected' => ['danger', translate('rejected')],
    ];
    [$tone, $state] = $states[$refund['status']] ?? ['neutral', translate('pending')];
@endphp

@section('content')
    <x-k.area name="returns" script />
    <div class="content container-fluid k-return">
        <header class="k-return__head">
            <a class="k-round" href="{{ route('admin.refund-section.refund.list', ['status' => $refund['status']]) }}" aria-label="{{ translate('refund_requests') }}" data-k-tip="{{ translate('refund_requests') }}"><x-k.icon name="chevron-start" :size="18" directional /></a>
            <h1>{{ translate('refund_request') }} <span class="k-num" dir="ltr">{{ $refund->id }}</span></h1>
            <x-k.badge :tone="$tone">{{ $state }}</x-k.badge>
            <p>
                <time datetime="{{ $refund['created_at'] }}">{{ dateForItsReaders($refund['created_at'], 'l j F Y, g:i A') }}</time>
                @if (StorefrontChoice::isTold(country: $order['storefront_country']))<span class="k-return__market"><x-k.flag :market="$order['storefront_country']" /> {{ StorefrontChoice::nameOf(country: $order['storefront_country']) }}</span>@endif
                <a href="{{ route('admin.orders.details',['id'=>$order->id]) }}">{{ translate('Order') }} <span class="k-num" dir="ltr">{{ $order->id }}</span></a>
            </p>
        </header>

        @include('admin-views.refund.partials.details._road')

        <div class="k-return__case">
            <div class="k-return__wide">
                @include('admin-views.refund.partials.details._table')
                @include('admin-views.refund.partials.details._asked', ['sendTo' => route('admin.refund-section.refund.send-another', ['id' => $refund->id])])
                @include('admin-views.refund.partials.details._second-look', ['answerTo' => null])
                <div class="k-return__below">
                    @include('admin-views.refund.partials.details._story')
                    @include('admin-views.refund.partials.details._people')
                </div>
            </div>
            @include('admin-views.refund.partials.details._decision')
        </div>
    </div>

    @if ($refund['status'] != 'refunded')
        @include('admin-views.refund.partials._approval-modal', ['refund' => $refund])
        @include('admin-views.refund.partials._reject-modal', ['refund' => $refund])
        @include('admin-views.refund.partials._refund-modal', ['refund' => $refund, 'walletStatus' => $walletStatus, 'walletAddRefund' => $walletAddRefund])
    @endif
    @if (count($refund->images_full_url) > 0)
        @include('admin-views.refund.partials._img-view-modal')
    @endif
@endsection
