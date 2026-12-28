{{-- The street of the vendors at night: what they earned together, and the shops that sold most, each house as high as its sales, in the currency that is open. --}}
@php
    use App\Services\Reports\WhoSoldMost;
@endphp
<section class="k-pane k-night k-stage k-street-stage">
    @foreach ($earningBlocks as $block)
        @php
            $houses = WhoSoldMost::of(rows: $everyVendor, money: $money, block: $block);
        @endphp
        <div class="k-street-stage__one" {{ $money->marks($block) }}>
            <div class="k-goods-stage__words">
                <div class="k-lead">
                    <h2 class="k-lead__name">{{ translate('total_Shop_Earnings') }}</h2>
                    <b class="k-lead__value" data-k-count="{{ $block['total_store_earning'] }}">{{ orderMoney(order: $block, amount: $block['total_store_earning']) }}</b>
                </div>
                <dl class="k-street-stage__facts">
                    <div><dt>{{ translate('products') }}</dt><dd class="k-num">{{ number_format($total_product) }}</dd></div>
                    <div><dt>{{ translate('total_Deliveryman') }}</dt><dd class="k-num">{{ number_format($deliveryman) }}</dd></div>
                </dl>
            </div>
            @if (count($houses))
                <ol class="k-street" style="--k-many: {{ count($houses) }}" aria-label="{{ translate('which_vendors_sold_the_most') }}">
                    @foreach ($houses as $house)
                        @php
                            $shop = $house['row']->seller?->shop?->name ?? translate('not_found');
                        @endphp
                        <li style="--k-share: {{ $house['share'] }}; --k-turn: {{ $loop->index }}">
                            <a href="{{ route('admin.vendors.view', ['id' => $house['row']->seller_id]) }}" data-k-tip="{{ $shop }}">
                                <span class="k-street__place" aria-hidden="true"><i class="k-street__house"><i></i></i></span>
                                <span class="k-street__name" dir="auto">{{ $shop }}</span>
                                <b dir="ltr">{{ orderMoney(order: $house['row'], amount: $house['row']->total_order_amount) }}</b>
                            </a>
                        </li>
                    @endforeach
                </ol>
            @else
                <x-k.empty scene="candle_out" :title="translate('nothing_was_sold_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
            @endif
        </div>
    @endforeach
</section>
