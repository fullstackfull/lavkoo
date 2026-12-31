{{-- Which piece goes back: one touch on it opens its form, or what became of it. --}}
<div class="modal fade" id="refund_request" tabindex="-1" aria-labelledby="refund_requestLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="lk-window__head">
                <h2 class="lk-window__title" id="refund_requestLabel">{{ translate('which_piece_goes_back') }}</h2>
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-lk.icon name="close" /></button>
            </div>
            <ul class="lk-window__body lk-pieces">
                @foreach ($order->details as $key=>$detail)
                    @php($product = $detail?->productAllStatus ?? json_decode($detail->product_details, true))
                    @if($product)
                        <?php
                        $refund_day_limit = \App\Services\Refund\WhenACustomerMayAskForARefund::daysOf($detail);
                        $current = \Carbon\Carbon::now();
                        $length = $detail?->refund_started_at?->diffInDays($current);
                        $piecesLeft = app(\App\Services\Refund\PiecesOfALine::class)->left($detail);
                        ?>
                        <li>
                            <x-lk.arch class="lk-piece__photo" :src="getStorageImages(path: $detail?->productAllStatus?->thumbnail_full_url, type: 'product')" :width="144" :height="180" />
                            <div>
                                <b dir="auto">{{isset($product['name']) ? Str::limit($product['name'],60) : ''}}</b>
                                <p><bdi>{{$detail->qty}} × {{ webCurrencyConverter($detail->price) }}</bdi></p>
                                <x-lk.price :now="webCurrencyConverter(($detail->qty * $detail->price) + $detail?->tax - $detail->discount)" />
                            </div>
                            @if($detail->refund_request !=0)
                                <x-lk.button small class="action-get-refund-details" data-route="{{ route('refund-details', ['id'=>$detail->id]) }}">{{translate('how_far_it_is')}}</x-lk.button>
                            @endif
                            @if($refund_day_limit > 0 && !is_null($length) && $length <= $refund_day_limit && $detail->refund_request == 0)
                                <x-lk.button kind="main" small data-dismiss="modal" data-toggle="modal" data-target="#refundModal{{$detail->id}}">{{ translate('give_it_back') }}</x-lk.button>
                            @elseif($refund_day_limit > 0 && !is_null($length) && $length <= $refund_day_limit && $piecesLeft > 0)
                                <x-lk.button kind="main" small data-dismiss="modal" data-toggle="modal" data-target="#refundModal{{$detail->id}}">{{ translate('give_back_more_of_it') }}</x-lk.button>
                            @endif
                        </li>
                    @endif
                @endforeach
            </ul>
        </div>
    </div>
</div>
