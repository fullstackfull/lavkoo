{{-- What the book is written about: the orders, the products and the shops of the period. --}}
@php
    $covers = [
        [translate('total_Orders'), $order_data['total_orders'], [translate('in_House_Orders') => $order_data['in_house_orders'], translate('vendor_Orders') => $order_data['seller_orders']]],
        [translate('total_Products'), $order_data['total_in_house_products'] + $order_data['total_seller_products'], [translate('in_House_Products') => $order_data['total_in_house_products'], translate('vendor_Products') => $order_data['total_seller_products']]],
        [translate('total_Stores'), $order_data['total_stores'], []],
    ];
@endphp
<x-k.pane class="k-covers" :title="translate('what_the_book_covers')">
    @foreach ($covers as [$words, $inAll, $parts])
        <div class="k-covers__one">
            <p><span>{{ $words }}</span><b class="k-num">{{ number_format($inAll) }}</b></p>
            @if ($parts)
                <div class="k-covers__bar" aria-hidden="true">@foreach ($parts as $part => $count)@if ($count > 0)<i style="--k-part: {{ $count }}"></i>@endif @endforeach</div>
                <ul>@foreach ($parts as $part => $count)<li>{{ $part }}: <b class="k-num">{{ number_format($count) }}</b></li>@endforeach</ul>
            @endif
        </div>
    @endforeach
</x-k.pane>
