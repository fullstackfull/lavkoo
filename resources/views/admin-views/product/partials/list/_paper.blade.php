{{-- A product a shop laid on the counter: what it wants to sell, for how much and how many, how long it has been waiting, and the way to its file, where it is taken or refused. Expects `product`, `tracksCountry` and `tracksSource`. --}}
@php
    use App\Services\Fulfillment\ProductSource;
    use App\Services\Storefront\StorefrontChoice;

    $viewUrl = route('admin.products.view', ['addedBy' => $product['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $product['id']]);
    $before = productMoney($product, $product['unit_price']);
    $reduced = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product->unit_price, from: 'panel');
    $isRefused = $product['request_status'] == 2;
    $days = (int) $product['created_at']?->copy()->startOfDay()->diffInDays(now()->startOfDay());
    $waits = match ($days) { 0 => translate('less_than_a_day'), 1 => translate('one_day'), 2 => translate('two_days'), default => countOf(of: 'day', count: $days) };
    $soldIn = $tracksCountry && $product['storefront_country'] ? StorefrontChoice::nameOf(country: $product['storefront_country']) : null;
    $source = $tracksSource ? ProductSource::of($product['fulfillment_provider'] ?? null) : null;
@endphp
<li @class(['k-asked', 'is-refused' => $isRefused]) data-k-row="{{ $product['id'] }}">
    <a class="k-asked__niche" href="{{ $viewUrl }}" tabindex="-1" aria-hidden="true"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="132" height="168" loading="lazy"></a>
    <div class="k-asked__said">
        <p class="k-asked__who">@if ($soldIn)<x-k.flag :market="$product['storefront_country']" size="18" /><span class="visually-hidden">{{ $soldIn }}</span>@endif <bdi>{{ $product->seller?->shop?->name ?? $product->brand?->default_name }}</bdi></p>
        <h3><a href="{{ $viewUrl }}" dir="auto">{{ $product->nameForItsReader() }}</a></h3>
        <p class="k-asked__price"><b class="k-num">{{ $reduced }}</b>@if ($reduced !== $before)<del class="k-num">{{ $before }}</del>@endif</p>
        <dl>
            <div><dt>{{ translate('product_Type') }}</dt><dd>{{ $product['product_type'] === 'digital' ? translate('digital') : translate('physical') }}@if ($source === ProductSource::UNKNOWN) <x-k.badge tone="danger">{{ ProductSource::label($source) }}</x-k.badge>@elseif ($source) / {{ ProductSource::label($source) }}@endif</dd></div>
            <div><dt>{{ translate('stock') }}</dt><dd>@if ($product['product_type'] === 'physical')<span class="k-num">{{ number_format((int) $product->current_stock) }}</span>@else{{ translate('sent_as_a_file') }}@endif</dd></div>
            @if ($productWiseTax && count($product->taxVats))<div><dt>{{ translate('Vat/Tax') }}</dt><dd>@foreach ($product->taxVats as $taxVat)<span>{{ $taxVat?->tax?->name }} <span class="k-num">{{ percentInFigures(figure: $taxVat?->tax?->tax_rate) }}</span></span> @endforeach</dd></div>@endif
            <div><dt>{{ $isRefused ? translate('asked_on') : translate('waiting_since') }}</dt><dd>@if ($isRefused)<time datetime="{{ $product['created_at']?->toIso8601String() }}">{{ dateForItsReaders($product['created_at'], 'j F Y') }}</time>@else{{ $waits }}@endif</dd></div>
        </dl>
        @if ($isRefused)<blockquote><b>{{ translate('Denied_Note') }}</b> <bdi>{{ filled($product['denied_note']) ? $product['denied_note'] : translate('no_reason_was_written') }}</bdi></blockquote>@endif
    </div>
    <footer>
        <x-k.button :variant="$isRefused ? 'secondary' : 'primary'" :href="$viewUrl">{{ $isRefused ? translate('view') : translate('look_at_it_and_decide') }}</x-k.button>
        <span class="k-table__actions">
            @if ($product['status'] == 1)
                @include('admin-views.product.partials.list._switch')
            @endif
            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('admin.products.update', [$product['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('barcode') }}" aria-label="{{ translate('barcode') }}" href="{{ route('admin.products.barcode', [$product['id']]) }}"><x-k.icon name="barcode" :size="16" /></a>
            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="product-{{ $product['id'] }}"><x-k.icon name="trash" :size="16" /></button>
        </span>
        <form action="{{ route('admin.products.delete', [$product['id']]) }}" method="post" id="product-{{ $product['id'] }}">
            @csrf @method('delete')
        </form>
    </footer>
</li>
