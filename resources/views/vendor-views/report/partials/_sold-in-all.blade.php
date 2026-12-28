{{-- The pieces that were sold, how the goods of the period stand, and what was taken off them: a slip torn off the roll for each currency. --}}
@php
    $stands = ['active_product_count' => ['active', 'var(--p-em)'], 'pending_product_count' => ['pending', 'var(--p-sand)'], 'reject_product_count' => ['rejected', 'var(--p-fall)']];
    $goods = array_sum($product_count);
@endphp
<section class="k-sold">
    <div class="k-sold__said">
        <h2>{{ translate('Total_Product_Sale') }}</h2>
        <b class="k-num" data-k-count="{{ $total_product_sale }}">{{ number_format($total_product_sale) }}</b>
    </div>
    <div class="k-sold__slip">
        <h2>{{ translate('total_Discount_Given') }}<x-k.icon name="info" :size="15" tabindex="0" data-k-tip="{{ translate('product_wise_discounted_amount_will_be_shown_here') }}" /></h2>
        @if (count($discount_blocks) > 1)
            <dl>@foreach ($discount_blocks as $block)<div><dt class="visually-hidden">{{ orderCurrencyCode(order: $block) }}</dt><dd>{{ orderMoney(order: $block, amount: $block['statistics']['discount_given']) }}</dd></div>@endforeach</dl>
        @else
            <b>{{ orderMoney(order: $discount_blocks[0], amount: $discount_blocks[0]['statistics']['discount_given']) }}</b>
        @endif
    </div>
    <div class="k-parts-of k-sold__goods">
        <p>{{ translate('total_Product') }}: <b class="k-num">{{ number_format($goods) }}</b></p>
        <div class="k-parts-of__bar" aria-hidden="true">@foreach ($stands as $name => [$words, $colour])@if ($product_count[$name] > 0)<i style="--k-part: {{ $product_count[$name] }}; --p-key: {{ $colour }}"></i>@endif @endforeach</div>
        <ul>@foreach ($stands as $name => [$words, $colour])<li><i class="k-key" style="--p-key: {{ $colour }}"></i>{{ translate($words) }}: <b class="k-num">{{ number_format($product_count[$name]) }}</b></li>@endforeach</ul>
    </div>
</section>
