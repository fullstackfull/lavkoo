{{-- To give a piece back: which one, why, a photograph of it, and what one gets back. --}}
@php($refundDetailsSummery = \App\Utils\OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $order_details['id']))
<div class="modal fade" id="refundModal{{$id}}" tabindex="-1" aria-labelledby="refundRequestModalLabel{{ $id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <form action="{{route('refund-store')}}" method="post" enctype="multipart/form-data" class="modal-content lk-gives-back form-advance-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            <input type="hidden" name="order_details_id" value="{{ $order_details->id }}">
            <input type="hidden" name="amount" value="{{ $refundDetailsSummery['total_refundable_amount'] }}">
            <div class="lk-window__head">
                <h2 class="lk-window__title" id="refundRequestModalLabel{{ $id }}">{{ translate('give_it_back') }}</h2>
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            </div>
            <div class="lk-window__body lk-giveback">
                @include('web-views.users-profile.orders._giveback')
            </div>
            <div class="lk-window__foot"><button type="submit" class="lk-btn is-main">{{translate('send_request')}}</button></div>
        </form>
    </div>
</div>
