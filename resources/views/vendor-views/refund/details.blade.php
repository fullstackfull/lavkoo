{{-- One return as the shop judges it: what it sent and what the customer shows, face to face, and the card it answers on. --}}
@extends('layouts.vendor.app')

@section('title', translate('refund_details'))

@php
    use App\Services\Refund\RoadOfRefunds;
    use App\Utils\OrderManager;

    $states = [
        'pending' => ['warning', translate('wait_for_your_answer')], 'approved' => ['info', translate('approved')],
        'refunded' => ['success', translate('money_given_back')], 'rejected' => ['danger', translate('rejected')],
    ];
    [$tone, $state] = $states[$refund['status']] ?? ['neutral', translate('pending')];
    $falls = RoadOfRefunds::falls(summary: OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $refund->orderDetails->id), quantity: $refund->orderDetails->qty);
    $mayAnswer = $refund['status'] != 'refunded';
@endphp

@section('content')
    <x-k.area name="returns" script />
    <x-k.area name="shop-day" script />
    <div class="content container-fluid k-came">
        <header class="k-came__head">
            <a class="k-round" href="{{ route('vendor.refund.index', ['status' => $refund['status']]) }}" aria-label="{{ translate('refund_requests') }}" data-k-tip="{{ translate('refund_requests') }}"><x-k.icon name="chevron-start" :size="18" directional /></a>
            <h1>{{ translate('refund_request') }} <span class="k-num" dir="ltr">{{ $refund->id }}</span></h1>
            <x-k.badge :tone="$tone">{{ $state }}</x-k.badge>
            <p>
                <time datetime="{{ $refund['created_at'] }}">{{ dateForItsReaders($refund['created_at'], 'l j F Y, g:i A') }}</time>
                <a href="{{route('vendor.orders.details',['id'=>$order->id])}}">{{ translate('Order') }} <span class="k-num" dir="ltr">{{ $order->id }}</span></a>
            </p>
        </header>

        @include('vendor-views.refund.partials.details._faces')
        @include('admin-views.refund.partials.details._asked', ['sendTo' => route('vendor.refund.send-another', ['id' => $refund->id])])
        @include('admin-views.refund.partials.details._second-look', ['answerTo' => route('vendor.refund.second-look')])
        @include('vendor-views.refund.partials.details._reply')

        <div class="k-came__below">
            @include('vendor-views.refund.partials.details._money')
            @include('vendor-views.refund.partials.details._story')
        </div>
    </div>

    @if ($mayAnswer)
    @if ($refund['change_by'] !='admin')
        @if($refund['denied_count'] < 2)
            @include('vendor-views.refund.partials._reject-modal', ['window' => 'rejectModal', 'returnsTo' => route('vendor.refund.index', ['status' => $refund['status']])])
        @endif
        @if($refund['approved_count'] < 2)
            @include('vendor-views.refund.partials._approval-modal', ['window' => 'approveModal', 'returnsTo' => route('vendor.refund.index', ['status' => $refund['status']])])
        @endif
    @endif
    @endif
    @if (count($refund->images_full_url ?? []) > 0)
        @include('vendor-views.refund.partials._img-view-modal')
    @endif
@endsection
