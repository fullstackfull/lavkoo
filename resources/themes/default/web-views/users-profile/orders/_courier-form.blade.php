{{-- What the courier is rated with, in its window and on its page. --}}
@php($given = $order->deliveryManReview ?? null)
<form action="{{route('submit-deliveryman-review')}}" method="post" enctype="multipart/form-data" class="lk-window__body lk-review" data-lk-waits>
    @csrf
    <input name="order_id" value="{{$order->id}}" hidden>
    @include('layouts.front-end.partials.modal._rate', ['id' => 'courier', 'rating' => (int) ($given?->rating ?? 0), 'question' => translate('rate_the_delivery_quality')])
    <x-lk.field :label="translate('have_thoughts_to_share')" for="courier-comment" free>
        <textarea rows="4" name="comment" id="courier-comment" placeholder="{{translate('best_delivery_service,_highly_recommended')}}">{{$given->comment ?? ''}}</textarea>
    </x-lk.field>
    <button type="submit" class="lk-btn is-main is-wide">@if(isset($order->deliveryManReview->comment) || isset($order->deliveryManReview->rating)){{translate('update')}}@else{{translate('submit')}}@endif</button>
</form>
