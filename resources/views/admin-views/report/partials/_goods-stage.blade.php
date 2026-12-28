{{-- The pieces sold from the products of the period and, on the shelf, the products they were. --}}
@php
    $stands = ['active_product_count' => ['active', 'var(--p-em)'], 'pending_product_count' => ['pending', 'var(--p-sand)'], 'reject_product_count' => ['rejected', 'var(--p-fall)']];
    $goods = $product_count['reject_product_count'] + $product_count['active_product_count'] + $product_count['pending_product_count'];
@endphp
<section class="k-pane k-night k-stage k-goods-stage">
    <div class="k-goods-stage__words">
        <div class="k-lead">
            <h2 class="k-lead__name">{{ translate('Total_Product_Sale') }}</h2>
            <b class="k-lead__value" data-k-count="{{ $total_product_sale }}">{{ number_format($total_product_sale) }}</b>
        </div>
        <div class="k-parts-of">
            <p>{{ translate('total_Product') }}: <b class="k-num">{{ number_format($goods) }}</b></p>
            <div class="k-parts-of__bar" aria-hidden="true">@foreach ($stands as $name => [$words, $colour])@if ($product_count[$name] > 0)<i style="--k-part: {{ $product_count[$name] }}; --p-key: {{ $colour }}"></i>@endif @endforeach</div>
            <ul>@foreach ($stands as $name => [$words, $colour])<li><i class="k-key" style="--p-key: {{ $colour }}"></i>{{ translate($words) }}: <b class="k-num">{{ number_format($product_count[$name]) }}</b></li>@endforeach</ul>
        </div>
    </div>
    @include('admin-views.report.partials._heaviest', ['counted' => translate('pieces_delivered')])
</section>
