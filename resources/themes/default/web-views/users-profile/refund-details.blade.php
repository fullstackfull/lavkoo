{{-- How far the returns of a line came. The page of the order asks for it and shows it in its window; opened by its own address it stands in refund-details-page. --}}
@php($refundDetailsSummery = \App\Utils\OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $order_details['id']))
@foreach ($refunds as $refund)
    @include('web-views.users-profile.orders._return', ['told' => $told[$loop->index]])
@endforeach
