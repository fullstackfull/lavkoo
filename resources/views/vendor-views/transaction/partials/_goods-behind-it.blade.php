{{-- The products of the shop and how they stand. --}}
<x-k.pane class="k-covers" :title="translate('total_Products')">
    <div class="k-covers__one">
        <p><span>{{ translate('total_Products') }}</span><b class="k-num">{{ number_format($product_data['total_products']) }}</b></p>
        <div class="k-covers__bar" aria-hidden="true">@foreach (['active_products', 'inactive_products', 'pending_products'] as $name)@if ($product_data[$name] > 0)<i style="--k-part: {{ $product_data[$name] }}"></i>@endif @endforeach</div>
        <ul>@foreach (['active_products' => translate('active_products'), 'inactive_products' => translate('inactive_products'), 'pending_products' => translate('pending_Products')] as $name => $words)<li>{{ $words }}: <b class="k-num">{{ number_format($product_data[$name]) }}</b></li>@endforeach</ul>
    </div>
</x-k.pane>
