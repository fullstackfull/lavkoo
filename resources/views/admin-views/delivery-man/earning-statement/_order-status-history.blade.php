{{-- The answer inside #exampleModalLong: every step of one order with its day, and how long it took from the step before. --}}
<button type="button" class="k-dialog__close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
<header class="k-dialog__head">
    <h2 id="exampleModalLongTitle">{{ translate('history_of_Order_No') }} <span class="k-num">{{ $histories[0]->order_id ?? request()->route('order') }}</span></h2>
</header>
<div class="modal-body">
    @if (count($histories) > 0)
        <ol class="k-days-of-it">
            @foreach ($histories as $history)
                @php
                    $isGone = in_array($history->status, ['returned', 'failed', 'canceled'], true);
                    $before = $loop->first ? null : $histories[$loop->index - 1]->created_at;
                @endphp
                <li @class(['is-gone' => $isGone])>
                    <b>
                        @if($history->status == 'pending')
                            {{ translate('pending') }}
                        @elseif($history->status == 'confirmed')
                            {{ translate('confirmed') }}
                        @elseif($history->status == 'processing')
                            {{ translate('packaging') }}
                        @elseif($history->status == 'out_for_delivery')
                            {{ translate('out_for_delivery') }}
                        @elseif($history->status == 'delivered')
                            {{ translate('delivered') }}
                        @elseif($history->status == 'returned')
                            {{ translate('returned') }}
                        @elseif($history->status == 'failed')
                            {{ translate('failed_to_Deliver') }}
                        @elseif($history->status == 'canceled')
                            {{ translate('canceled') }}
                        @else
                            {{ translate($history->status) }}
                        @endif
                    </b>
                    <time datetime="{{ $history->created_at }}">{{ dateForItsReaders($history->created_at, 'l j F Y, g:i A') }}</time>
                    @if ($before && $history->created_at->diffInMinutes($before, true) >= 1)<span>{{ translate('time_since_the_step_before') }}: {{ $history->created_at->locale(getLanguageCode(country_code: getDefaultLanguage()))->diffForHumans($before, true) }}</span>@endif
                </li>
            @endforeach
        </ol>
    @else
        <p class="k-days-of-it__none">{{ translate('no_history_for_this_order') }}</p>
    @endif
</div>
