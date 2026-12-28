{{-- The product as a customer meets it: in a list, on a phone and on a computer. It is one drawing in three frames, and it follows every key. --}}
@php
    use App\Services\Catalog\PriceAsItIsMet;
    use App\Services\Catalog\ProductFormPrefill;
    use App\Services\Catalog\ProductShelf;

    $product ??= null;
    $limit = ProductShelf::limitOf($product);
    $prefill = app(ProductFormPrefill::class);
    $isFlat = $product?->discount_type === 'flat';
    $met = PriceAsItIsMet::of(
        unitPrice: (float) ($product ? $prefill->amount($product->unit_price) : 0),
        discount: (float) ($product ? ($isFlat ? $prefill->amount($product->discount) : $prefill->figure($product->discount)) : 0),
        discountType: $isFlat ? 'flat' : 'percent',
    );
@endphp
<x-k.look class="k-stage" :title="translate('as_the_customer_meets_it')">
    <x-slot:beside>
        <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('as_the_customer_meets_it') }}">
            <button type="button" data-k-stage-view="list" aria-pressed="true">{{ translate('in_the_list') }}</button>
            <button type="button" data-k-stage-view="phone" aria-pressed="false">{{ translate('phone') }}</button>
            <button type="button" data-k-stage-view="computer" aria-pressed="false">{{ translate('computer') }}</button>
        </div>
    </x-slot:beside>
    <div class="k-stage__room" data-k-stage data-view="list">
        <div class="k-stage__frame">
            <div class="k-window__bar"><svg viewBox="0 0 48 24" fill="none" stroke="currentColor" stroke-width="4" aria-hidden="true"><path d="M24 12C18 4 13 3 9.5 3a9 9 0 0 0 0 18C13 21 18 20 24 12s11-9 14.5-9a9 9 0 0 1 0 18C35 21 30 20 24 12Z"/></svg><span class="k-window__address">{{ preg_replace('~^https?://~', '', url('/')) }}</span></div>
            <div class="k-stage__sheet">
                <div class="k-stage__photo">
                    <img data-k-mirror-picture="image" src="{{ $product ? getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') : '' }}" alt="" @unless ($product) hidden @endunless>
                    <x-k.icon name="image" :size="30" />
                    <span class="k-stage__off" data-k-stage-off @if ($met['off'] === null) hidden @endif><bdi dir="ltr">{{ $met['off'] }}</bdi></span>
                    <span class="k-stage__gone" data-k-stage-gone hidden>{{ translate('sold_out') }}</span>
                </div>
                <div class="k-stage__says">
                    <span class="k-stage__brand" data-k-mirror="brand_id" dir="auto"></span>
                    <strong class="k-stage__name" data-k-mirror="name" data-k-empty="{{ translate('Product_Name') }}" dir="auto"></strong>
                    <span class="k-stage__price" data-k-stage-price data-asks="{{ route('admin.products.price-as-met') }}" @if ($product && !request('product-gallery')) data-product="{{ $product->id }}" @endif>
                        <bdi data-k-price-now>{{ $met['price'] }}</bdi>
                        <s data-k-price-before @if ($met['before'] === null) hidden @endif><bdi>{{ $met['before'] }}</bdi></s>
                    </span>
                    <span class="k-stage__colours" data-k-stage-colours aria-hidden="true"></span>
                    <span class="k-stage__sizes" data-k-stage-sizes dir="auto"></span>
                    <span class="k-stage__buy" aria-hidden="true">{{ translate('add_to_cart') }}</span>
                </div>
            </div>
        </div>
        <figure class="k-stage__stock" data-k-stage-stock data-limit="{{ $limit }}" data-full="{{ translate('in_stock') }}" data-low="{{ translate('Low_Stock') }}" data-gone="{{ translate('Out_of_Stock') }}">
            <i data-k-bottle="drop" data-k-level="0" data-k-state="gone" aria-hidden="true"></i>
            <figcaption>
                <b class="k-num" data-k-stage-left>0</b>
                <span data-k-stage-state></span>
                <small>{{ translate('low_from') }} <bdi class="k-num">{{ $limit }}</bdi></small>
            </figcaption>
        </figure>
        <figure class="k-stage__handed" data-k-stage-handed hidden>
            <div class="k-stage__papers" data-k-stage-papers aria-hidden="true"></div>
            <figcaption>
                <b>{{ translate('the_file') }}</b>
                <span data-k-mirror="digital_product_type"></span>
            </figcaption>
        </figure>
    </div>
</x-k.look>
