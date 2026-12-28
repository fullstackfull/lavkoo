@php
    use App\Services\Catalog\ProductCopyToCountry;
    use App\Services\Storefront\ProductCountry;

    $copyTargets = app(ProductCopyToCountry::class)->targetsFor(source: $product);
@endphp
@if (count($copyTargets) > 0)
    <form action="{{ route('admin.products.copy-to-country', ['id' => $product['id']]) }}" method="post" class="k-sends">
        @csrf
        <label for="copy-to-country-{{ $product['id'] }}">{{ translate('copy_this_product_to_another_country') }}</label>
        <div>
            <select class="k-select" name="storefront_country" id="copy-to-country-{{ $product['id'] }}" required>
                <option value="" selected disabled>{{ translate('copy_to_country') }}</option>
                @foreach ($copyTargets as $copyTarget)
                    <option value="{{ $copyTarget }}">{{ ProductCountry::label(country: $copyTarget) }}</option>
                @endforeach
            </select>
            <button type="submit" class="k-btn k-btn--secondary">{{ translate('copy') }}</button>
        </div>
        <small>{{ translate('the_copy_starts_with_no_stock_and_no_price_and_is_not_published_until_you_set_them') }}</small>
    </form>
@endif
