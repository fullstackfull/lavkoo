{{-- What was bought, piece by piece, and what can be done with each. --}}
<?php $digitalProduct = false; ?>
@foreach ($order->details as $key=>$detail)
    @if(isset($detail->product->digital_product_type))
        <?php
        $digitalProduct = $detail->product->product_type === 'digital' ? true : false;
        ?>
        @if($digitalProduct === true)
            @break
        @else
            @continue
        @endif
    @endif
@endforeach
<section class="lk-pane lk-things">
    <div class="lk-pane__head"><h2 class="lk-pane__title">{{ translate('what_you_ordered') }}</h2><span>{{ \App\Services\Monitoring\InWords::counted('piece', (int) $order->details->sum('qty')) }}</span></div>
    <ul>
        @foreach ($order->details as $key => $detail)
            @php($product = $detail?->productAllStatus ?? json_decode($detail->product_details, true))
            @if($product)
                <?php
                $refund_day_limit = \App\Services\Refund\WhenACustomerMayAskForARefund::daysOf($detail);
                $current = \Carbon\Carbon::now();
                $length = $detail?->refund_started_at?->diffInDays($current);
                $piecesLeft = app(\App\Services\Refund\PiecesOfALine::class)->left($detail);
                ?>
                <li class="lk-thing">
                    <x-lk.arch class="lk-thing__photo" :href="route('product',$product['slug'])" :src="getStorageImages(path: $detail?->productAllStatus?->thumbnail_full_url, type: 'product')" :width="168" :height="210" tabindex="-1" aria-hidden="true" />
                    <div class="lk-thing__said">
                        <a class="lk-thing__name" dir="auto" href="{{route('product',[$product['slug']])}}">{{isset($product['name']) ? Str::limit($product['name'], 60) : ''}}</a>
                        <p class="lk-thing__facts">
                            @if($detail->variant)<bdi>{{$detail->variant}}</bdi>@endif
                            <span><bdi>{{$detail->qty}} × {{ webCurrencyConverter($detail->price) }}</bdi></span>
                            @if ($detail->discount > 0)<span class="is-saved">{{ translate('discount') }} <bdi>{{webCurrencyConverter($detail->discount)}}</bdi></span>@endif
                        </p>
                        @if($detail->refund_request == 1)
                            <p class="lk-state is-waiting"><x-lk.icon name="clock" />{{translate('refund_pending')}}</p>
                        @elseif($detail->refund_request == 2)
                            <p class="lk-state is-good"><x-lk.icon name="check" />{{translate('refund_approved')}}</p>
                        @elseif($detail->refund_request == 3)
                            <p class="lk-state is-back"><x-lk.icon name="close-circle" />{{translate('refund_rejected')}}</p>
                        @elseif($detail->refund_request == 4)
                            <p class="lk-state is-good"><x-lk.icon name="undo" />{{translate('refund_refunded')}}</p>
                        @endif
                    </div>
                    <x-lk.price class="lk-thing__sum" :now="webCurrencyConverter(($detail->qty*$detail->price)-$detail->discount)" />
                    @if(
                        ($order->order_type == 'default_type' && ($order->order_status=='delivered' || (isset($digitalProduct) && ($order->payment_status == 'paid' && $digitalProduct)))) ||
                        ($order->order_type != 'default_type' && $order->order_status=='delivered')
                    )
                        <div class="lk-thing__do">
                            @if($order->order_type == 'default_type' && $order->order_status=='delivered')
                                @if (isset($detail->product))
                                    <x-lk.button small icon="star" data-toggle="modal" data-target="#submitReviewModal{{$detail->id}}">
                                        @if (isset($detail->reviewData))
                                            {{translate('Update_Review')}}
                                        @else
                                            {{translate('Give_Review')}}
                                        @endif
                                    </x-lk.button>
                                @endif
                                @if($detail->refund_request !=0)
                                    <x-lk.button small class="action-get-refund-details" data-route="{{ route('refund-details', ['id'=>$detail->id]) }}">{{translate('refund_details')}}</x-lk.button>
                                @endif
                                @if($refund_day_limit > 0 && !is_null($length) && $length <= $refund_day_limit && $detail->refund_request == 0)
                                    <x-lk.button small icon="undo" data-toggle="modal" data-target="#refundModal{{$detail->id}}">{{ translate('give_it_back') }}</x-lk.button>
                                @elseif($refund_day_limit > 0 && !is_null($length) && $length <= $refund_day_limit && $piecesLeft > 0)
                                    <x-lk.button small icon="undo" data-toggle="modal" data-target="#refundModal{{$detail->id}}">{{ translate('give_back_more_of_it') }}</x-lk.button>
                                @endif
                            @endif
                            @if($product && $order->payment_status == 'paid' && isset($product['digital_product_type']) && $product['digital_product_type'] == 'ready_product')
                                <x-lk.button small icon="download" class="action-digital-product-download" data-link="{{ route('digital-product-download', $detail->id) }}">{{ translate('download') }}</x-lk.button>
                            @elseif($product && $order->payment_status == 'paid' && isset($product['digital_product_type']) && $product['digital_product_type'] == 'ready_after_sell')
                                @if($detail->digital_file_after_sell)
                                    <x-lk.button small icon="download" class="action-digital-product-download" data-link="{{ route('digital-product-download', $detail->id) }}">{{ translate('download') }}</x-lk.button>
                                @else
                                    <span class="lk-state is-waiting"><x-lk.icon name="hourglass" />{{ translate('the_shop_has_not_uploaded_the_file_yet') }}</span>
                                @endif
                            @endif
                        </div>
                    @endif
                </li>
            @endif
        @endforeach
    </ul>
</section>
