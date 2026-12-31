{{-- What it is, for whoever looks it up. --}}
<section class="k-file__facts" aria-label="{{ translate('general_information') }}">
    <h2 class="k-title">{{ translate('general_information') }}</h2>
    <x-k.facts lines>
        @if ($product?->product_type == 'physical' && isset($product->brand))
            <div><dt>{{ translate('brand') }}</dt><dd><bdi>{{ $product?->brand?->default_name ?? translate('brand_not_found') }}</bdi></dd></div>
        @endif
        <div><dt>{{ translate('category') }}</dt><dd><bdi>{{ $product->category?->default_name ?? translate('category_not_found') }}</bdi></dd></div>
        <div><dt>{{ translate('product_type') }}</dt><dd>{{ $product->product_type === 'digital' ? translate('digital') : translate('physical') }}</dd></div>
        @if ($product->product_type == 'physical')
            <div><dt>{{ translate('product_unit') }}</dt><dd><bdi>{{ $product['unit'] }}</bdi></dd></div>
            <div>
                <dt>{{ translate('shipping_cost') }}</dt>
                <dd><span class="k-num">{{ productMoney(product: $product, amount: $product->shipping_cost) }}</span>@if ($product->multiply_qty == 1) <small>{{ translate('multiply_with_quantity') }}</small>@endif</dd>
            </div>
        @endif
        @if ($product->discount > 0)
            <div><dt>{{ translate('discount') }}</dt><dd class="k-num">@if ($product->discount_type == 'percent'){{ percentInFigures(figure: $product->discount) }}@else{{ productMoney(product: $product, amount: $product->discount) }}@endif</dd></div>
        @endif
        @if ($productWiseTax)
            @foreach ($product?->taxVats as $taxVat)
                <div><dt>{{ $taxVat->tax->name }}</dt><dd class="k-num">{{ percentInFigures(figure: $taxVat->tax->tax_rate) }}</dd></div>
            @endforeach
        @endif
        <div><dt>{{ translate('product_SKU') }}</dt><dd class="k-num">{{ $product->code }}</dd></div>
        <div><dt>{{ translate('Created_At') }}</dt><dd>{{ dateForItsReaders(date: $product['created_at'], format: 'd F Y') }}</dd></div>
    </x-k.facts>
    @if (count($product->tags) > 0)
        <h3 class="k-file__tags">{{ translate('tags') }}</h3>
        <p class="k-file__tags">@foreach ($product->tags as $tag)<bdi>{{ $tag['tag'] }}</bdi>@endforeach</p>
    @endif
</section>
