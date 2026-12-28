{{-- One product of the list. Expects `product` and the switches of the list: `tracksCountry`, `tracksSource`, `productWiseTax`, `awaitingApproval`, `isInHouse`. --}}
@php
    use App\Services\Catalog\ProductShelf;
    use App\Services\Fulfillment\ProductSource;
    use App\Services\Storefront\StorefrontChoice;

    $viewUrl = route('admin.products.view', [
        'addedBy' => $product['added_by'] == 'seller' ? 'vendor' : 'in-house',
        'id' => $product['id'],
    ]);
    $before = productMoney($product, $product['unit_price']);
    $reduced = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product->unit_price, from: 'panel');
    $isPhysical = $product['product_type'] === 'physical';
    $limit = $isPhysical ? ProductShelf::limitOf(product: $product) : 1;
    $left = (int) $product->current_stock;
    $stands = match (true) { $left <= 0 => 'gone', $left <= $limit => 'low', default => 'full' };
    $soldIn = $tracksCountry && $product['storefront_country'] ? StorefrontChoice::nameOf(country: $product['storefront_country']) : null;
@endphp
<tr data-k-row="{{ $product['id'] }}" data-k-side="{{ route('admin.products.quick-view', ['id' => $product['id']]) }}" data-k-side-page="{{ $viewUrl }}" data-k-side-title="{{ translate('Product') }} {{ $product['id'] }}">
    <td class="k-cell--pick">
        <input type="checkbox" data-k-row-select value="{{ $product['id'] }}" aria-label="{{ translate('select_product') }} {{ $product['id'] }}">
    </td>

    <td class="k-cell--grows">
        <span class="k-ware">
            <img class="k-ware__niche" src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="56" loading="lazy" data-k-flies>
            <span class="k-ware__said">
                <a class="k-table__key" href="{{ $viewUrl }}" dir="auto" title="{{ $product['name'] }}">{{ $product['name'] }}</a>
                <span class="k-table__under">
                    @if ($soldIn)<i class="k-ware__land" title="{{ $soldIn }}"><x-k.flag :market="$product['storefront_country']" size="16" /><span class="visually-hidden">{{ $soldIn }}</span></i>@endif
                    <span class="k-num">{{ $product['id'] }}</span>
                    @if (!$isInHouse && $product->seller?->shop)<bdi>{{ $product->seller->shop->name }}</bdi>@elseif ($product->brand)<bdi>{{ $product->brand->default_name }}</bdi>@endif
                    @if ($product?->clearanceSale)<b>{{ translate('Clearance_Sale') }}</b>@endif
                </span>
            </span>
        </span>
    </td>

    <td class="k-cell--kind">
        {{ $product['product_type'] === 'digital' ? translate('digital') : translate('physical') }}
        @if ($tracksSource)
            {{-- A source this installation does not know is shown AS unknown, never as in-house:
                 the panel is where an operator would find out, and "in house" would hide it. --}}
            @php($source = ProductSource::of($product['fulfillment_provider'] ?? null))
            <span class="k-table__under">
                @if ($source === ProductSource::UNKNOWN)
                    <x-k.badge tone="danger">{{ ProductSource::label($source) }}</x-k.badge>
                @else
                    {{ ProductSource::label($source) }}
                @endif
            </span>
        @endif
    </td>

    @if ($tracksCountry)
        <td class="k-cell--land">@if ($soldIn)<span class="k-land"><x-k.flag :market="$product['storefront_country']" size="20" /> {{ $soldIn }}</span>@endif</td>
    @endif

    <td class="k-table__num">
        <span class="k-price"><span class="k-num">{{ $reduced }}</span>@if ($reduced !== $before)<del class="k-num">{{ $before }}</del>@endif</span>
    </td>

    <td class="k-cell--stock">
        @if ($product['product_type'] === 'physical')
            <span class="k-left is-{{ $stands }}">
                <i data-k-bottle="drop" data-k-level="{{ $stands === 'low' ? round(.08 + .22 * $left / $limit, 2) : min(1, round(.3 + .7 * ($left - $limit) / ($limit * 4), 2)) }}" data-k-state="{{ $stands }}" aria-hidden="true"></i>
                <span><b class="k-num">{{ number_format($left) }}</b>@if ($stands !== 'full')<small>{{ $stands === 'gone' ? translate('Out_of_Stock') : translate('Low_Stock') }}</small>@endif</span>
            </span>
        @else
            <span class="k-left is-file"><x-k.icon name="file" :size="18" /><small>{{ translate('sent_as_a_file') }}</small></span>
        @endif
    </td>

    @if ($productWiseTax)
        <td class="k-cell--tax">
            @forelse ($product?->taxVats as $taxVat)
                <span>{{ $taxVat?->tax?->name }} <span class="k-num">{{ $taxVat?->tax?->tax_rate }}%</span></span>
            @empty
                {{ translate('N/A') }}
            @endforelse
        </td>
    @endif

    <td class="k-cell--star">
        <span title="{{ $awaitingApproval ? translate('Non_approved_products_cannot_be_featured') : '' }}">
            <input type="checkbox" class="product-status-checkbox k-star-box" aria-label="{{ translate('show_as_featured') }}: {{ $product['name'] }}"
                   data-id="{{ $product['id'] }}"
                   data-action="{{ route('admin.products.featured-status') }}"
                   {{ $product['featured'] == 1 ? 'checked' : '' }}
                   {{ $awaitingApproval ? 'disabled' : '' }}>
        </span>
    </td>

    <td class="k-cell--switch">
        {{-- Kept as the project's confirm-modal switcher: turning a product off
             removes it from the storefront, so it keeps its confirmation step. --}}
        <form action="{{ route('admin.products.status-update') }}" method="post"
              id="product-status{{ $product['id'] }}-form" class="admin-product-status-form">
            @csrf
            <input type="hidden" name="id" value="{{ $product['id'] }}">
            <label class="switcher" for="products-status-update-{{ $product['id'] }}">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status"
                       id="products-status-update-{{ $product['id'] }}" aria-label="{{ translate('status') }}: {{ $product['name'] }}"
                       {{ $product['status'] == 1 ? 'checked' : '' }}
                       data-modal-type="input-change-form"
                       data-modal-form="#product-status{{ $product['id'] }}-form"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-off.png') }}"
                       data-on-title="{{ translate('Want_to_Turn_ON') . ' ' . str_replace("'", '`', $product['name']) . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                       data-off-title="{{ translate('Want_to_Turn_OFF') . ' ' . str_replace("'", '`', $product['name']) . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                       data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>">
                <span class="switcher_control"></span>
            </label>
        </form>
    </td>

    <td class="k-cell--do">
        <div class="k-table__actions">
            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('view') }}" aria-label="{{ translate('view') }}" href="{{ $viewUrl }}"><x-k.icon name="eye" :size="16" /></a>
            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('admin.products.update', [$product['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('barcode') }}" aria-label="{{ translate('barcode') }}" href="{{ route('admin.products.barcode', [$product['id']]) }}"><x-k.icon name="barcode" :size="16" /></a>
            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="product-{{ $product['id'] }}"><x-k.icon name="trash" :size="16" /></button>
        </div>
        <form action="{{ route('admin.products.delete', [$product['id']]) }}" method="post" id="product-{{ $product['id'] }}">
            @csrf @method('delete')
        </form>
    </td>
</tr>
