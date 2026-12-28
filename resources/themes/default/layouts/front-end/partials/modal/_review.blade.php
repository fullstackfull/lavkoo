<div class="modal fade lk-rises" id="submitReviewModal{{ $id }}" tabindex="-1" role="dialog" aria-labelledby="submitReviewModalLabel{{ $id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="lk-window__head">
                <div><h2 class="lk-window__title" id="submitReviewModalLabel{{ $id }}">{{ translate(($order_details->reviewData ?? null) ? 'update_review' : 'submit_a_review') }}</h2></div>
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
            </div>
            @include('layouts.front-end.partials.modal._review-form')
        </div>
    </div>
</div>
