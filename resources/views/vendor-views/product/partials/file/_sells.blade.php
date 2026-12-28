{{-- How it sells: the last thirty days, a bar for each, and what it brought since it stands in the shop. --}}
<section class="k-sells" aria-label="{{ translate('how_it_sells') }}">
    <div class="k-sells__now">
        <h2 class="k-title">{{ translate('sold_in_the_last_30_days') }}</h2>
        <strong class="k-num" data-k-count="{{ $recently }}">{{ number_format($recently) }}</strong>
    </div>
    <div class="k-sells__days">
        @if ($recently > 0)
            <div data-k-spark="{{ json_encode($days) }}" data-k-kind="bars"></div>
            <p><time>{{ dateForItsReaders(date: now()->subDays(count($days) - 1), format: 'd M') }}</time><time>{{ translate('today') }}</time></p>
        @else
            <p class="is-none">{{ translate('nothing_sold_in_these_days') }}</p>
        @endif
    </div>
    <dl class="k-sells__ever">
        <div><dt>{{ translate('Total_Qty_Sold') }}</dt><dd class="k-num">{{ number_format($product['total_qty_sold']) }}</dd></div>
        <div><dt>{{ translate('Total_Order_Amount') }}</dt><dd class="k-num">{{ productMoney(product: $product, amount: $product['priceSum'] - $product['discountSum']) }}</dd></div>
    </dl>
</section>
