{{-- Every kind of the product as a bottle on one shelf, filled as high as its stock stands beside the others. --}}
@php
    use App\Services\Catalog\ProductShelf;

    $kinds = json_decode($product['variation']);
    $limit = ProductShelf::limitOf(product: $product);
    $most = max($limit * 2, ...array_map(static fn ($kind): int => (int) ($kind->qty ?? 0), $kinds));
@endphp
<section class="k-kinds" aria-label="{{ translate('variations') }}">
    <h2 class="k-title">{{ translate('variations') }} <span class="k-num">{{ count($kinds) }}</span></h2>
    <ul>
        @foreach ($kinds as $value)
            @php $many = (int) ($value->qty ?? 0); $state = $many <= 0 ? 'gone' : ($many <= $limit ? 'low' : 'full'); @endphp
            <li class="is-{{ $state }}">
                <b class="k-num">{{ number_format($many) }}</b>
                <i data-k-bottle="square" data-k-level="{{ round(max(.08, $many / $most), 2) }}" data-k-state="{{ $state }}" aria-hidden="true"></i>
                <span class="k-kinds__rail" aria-hidden="true"></span>
                <strong dir="auto" title="{{ $value->type ?? $value->sku }}">{{ $value->type ?? $value->sku }}</strong>
                <span class="k-num">{{ productMoney(product: $product, amount: $value->price) }}</span>
                <small class="k-num" title="{{ translate('SKU') }}">{{ $value->sku }}</small>
            </li>
        @endforeach
    </ul>
</section>
