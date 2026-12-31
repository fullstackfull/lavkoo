{{-- One product of the shop's list. Expects `product`, `type`, `productWiseTax` and `whyItCameBack`. --}}
@php
    use App\Models\ProductChange;
    use App\Services\Catalog\ProductShelf;
    use App\Services\Catalog\ShopWindow;

    $viewUrl = route('vendor.products.view', [$product['id']]);
    $before = productMoney(product: $product, amount: $product['unit_price']);
    $reduced = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product->unit_price, from: 'panel');
    $state = ShopWindow::stateOf(product: $product);
    $limit = ProductShelf::limitOf(product: $product);
    $left = (int) $product->current_stock;
    [$stands, $level] = ProductShelf::bottleOf(left: $left, limit: $limit);
    $productName = str_replace("'", '`', $product->nameForItsReader());
@endphp
<tr data-k-row="{{ $product['id'] }}" data-k-side="{{ route('vendor.products.quick-view', ['id' => $product['id']]) }}" data-k-side-page="{{ $viewUrl }}" data-k-side-title="{{ translate('Product') }} {{ $product['id'] }}">
    <td class="k-cell--grows">
        <span class="k-ware">
            <img @class(['k-ware__niche', 'is-behind' => !in_array($state, [ShopWindow::FOR_SALE, ShopWindow::LOW], true)]) src="{{ getStorageImages(path:$product->thumbnail_full_url,type:'backend-product')}}" alt="" width="46" height="56" loading="lazy" data-k-flies>
            <span class="k-ware__said">
                <a class="k-table__key" href="{{ $viewUrl }}" dir="auto" title="{{ $product->nameForItsReader() }}">{{ $product->nameForItsReader() }}</a>
                <span class="k-table__under">
                    <span class="k-num">{{ $product['id'] }}</span>
                    @if ($product->brand)<bdi>{{ $product->brand->default_name }}</bdi>@endif
                    @if($product?->clearanceSale)
                        <b>{{ translate('Clearance_Sale') }}</b>
                    @endif
                    @if($product->request_status == 0)
                        <em class="k-waits">{{ translate('waits_for_the_platform') }}</em>
                    @endif
                    @isset($changes[$product['id']])
                        <em @class(['k-waits' => $changes[$product['id']]->state === ProductChange::WAITING, 'k-refused' => $changes[$product['id']]->state === ProductChange::REFUSED])>{{ $changes[$product['id']]->state === ProductChange::WAITING ? translate('your_change_waits_for_the_platform') : translate('your_change_was_refused') }}</em>
                    @endisset
                </span>
                @isset($whyItCameBack[$product['id']])
                    @include('vendor-views.product.partials._why-it-came-back', ['said' => $whyItCameBack[$product['id']]])
                @endisset
            </span>
        </span>
    </td>

    <td class="k-table__num">
        <span class="k-price"><span class="k-num">{{ $reduced }}</span>@if ($reduced !== $before)<del class="k-num">{{ $before }}</del>@endif</span>
    </td>

    <td class="k-cell--stock">
        @if ($product['product_type'] === 'physical')
            <span class="k-left is-{{ $stands }}">
                <i data-k-bottle="{{ ['drop', 'square', 'round', 'pump'][$product['id'] % 4] }}" data-k-level="{{ $level }}" data-k-state="{{ $stands }}" aria-hidden="true"></i>
                <span><b class="k-num">{{ number_format($left) }}</b>
                    @if ($product->current_stock <= 0)
                        <small>{{ translate('Out_of_Stock') }}</small>
                    @elseif ($left <= $limit)
                        <small>{{ translate('running_low') }}</small>
                    @endif
                </span>
            </span>
        @else
            <span class="k-left is-file"><x-k.icon name="file" :size="18" /><small>{{ translate('sent_as_a_file') }}</small></span>
        @endif
    </td>

    @if ($productWiseTax)
        <td class="k-cell--tax">
            @forelse ($product?->taxVats as $taxVat)
                <span>{{ $taxVat?->tax?->name }} <span class="k-num">{{ percentInFigures(figure: $taxVat?->tax?->tax_rate) }}</span></span>
            @empty
                {{ translate('N/A') }}
            @endforelse
        </td>
    @endif

    @if($type != 'new-request' )
        <td class="k-cell--switch">
            <form action="{{ route('vendor.products.status-update') }}" method="post" data-from="product-status"
                  id="product-status{{ $product['id']}}-form" class="admin-product-status-form">
                @csrf
                <input type="hidden" name="id" value="{{ $product['id']}}">
                <label class="switcher" title="{{ $product->request_status == 1 ? '' : translate('it_goes_on_sale_after_the_platform_approves_it') }}">
                    <input type="checkbox" class="switcher_input toggle-switch-message"
                           name="status" aria-label="{{ translate('on_sale_in_your_shop') }}: {{ $product->nameForItsReader() }}"
                           id="product-status{{ $product['id'] }}" value="1"
                           {{ $product['status'] == 1 ? 'checked' : '' }}
                           {{ $product->request_status != 1 && $product['status'] != 1 ? 'disabled' : '' }}
                           data-modal-id="toggle-status-modal"
                           data-toggle-id="product-status{{ $product['id'] }}"
                           data-on-title="{{ asked(translate('Want_to_Turn_ON').' '.$productName) }}"
                           data-off-title="{{ asked(translate('Want_to_Turn_OFF').' '.$productName) }}"
                           data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                           data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>">
                    <span class="switcher_control"></span>
                </label>
            </form>
        </td>
    @endif

    <td class="k-cell--do">
        <div class="k-table__actions">
            @if ($product->request_status == 2)
                <a class="k-btn k-btn--primary k-btn--sm" href="{{ route('vendor.products.update',[$product['id']]) }}"><x-k.icon name="edit" :size="15" /> {{ translate('put_it_right') }}</a>
            @else
                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('vendor.products.update',[$product['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
            @endif
            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('view') }}" aria-label="{{ translate('view') }}" href="{{ $viewUrl }}"><x-k.icon name="eye" :size="16" /></a>
            @if($type != 'new-request' )
                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('barcode') }}" aria-label="{{ translate('barcode') }}" href="{{ route('vendor.products.barcode', [$product['id']]) }}"><x-k.icon name="barcode" :size="16" /></a>
            @endif
            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="product-{{ $product['id']}}"><x-k.icon name="trash" :size="16" /></button>
        </div>
        <form action="{{ route('vendor.products.delete',[$product['id']]) }}"
              method="post" id="product-{{ $product['id']}}">
            @csrf @method('delete')
        </form>
    </td>
</tr>
