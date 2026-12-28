{{-- One product on the shelf of a shop. Expects `product`, `money` (its price, written), `productWiseTax`. --}}
@php
    $page = route('admin.products.view', ['addedBy' => ($product['added_by'] == 'seller' ? 'vendor' : 'in-house'), 'id' => $product['id']]);
    $asks = str_replace("'", '`', $product['name']) . (session('direction') === 'rtl' ? '؟' : '?');
    $isDisabled = $product['request_status'] !== 1;
@endphp
<li @class(['k-rack__ware', 'is-off' => $product['status'] != 1])>
    <a class="k-rack__niche" href="{{ $page }}"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-basic') }}" alt="" loading="lazy">
        @if($product?->clearanceSale)<b>{{ translate('Clearance_Sale') }}</b>@endif</a>
    <span class="k-rack__star" @if($isDisabled) title="{{ translate('Only approved products can be featured') }}" @else title="{{ translate('Highlight_this_product_on_the_homepage_by_marking_it_as_featured') }}" @endif>
        <input type="checkbox" class="product-status-checkbox k-star-box" aria-label="{{ translate('show_as_featured') }}: {{ $product['name'] }}"
               data-id="{{ $product['id'] }}" data-action="{{ route('admin.products.featured-status') }}"
               {{ $product['featured'] == 1 ? 'checked' : '' }}
               {{ $isDisabled ? 'disabled' : '' }}>
    </span>
    <form action="{{route('admin.products.status-update')}}" method="post" id="product-status{{$product['id']}}-form" class="k-rack__switch status-update-form reload-true">
        @csrf
        <input type="hidden" name="id" value="{{$product['id']}}">
        <label class="switcher" for="product-status{{$product['id']}}">
            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="product-status{{$product['id']}}"
                   aria-label="{{ translate('status') }}: {{ $product['name'] }}"
                   {{ $product['status'] == 1 ? 'checked':'' }}
                   data-modal-type="input-change-form"
                   data-modal-form="#product-status{{$product['id']}}-form"
                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-on.png') }}"
                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-off.png') }}"
                   data-on-title="{{ translate('Want_to_Turn_ON') . ' ' . $asks }}"
                   data-off-title="{{ translate('Want_to_Turn_OFF') . ' ' . $asks }}"
                   data-on-message="<p>{{translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app')}}</p>"
                   data-off-message="<p>{{translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app')}}</p>"
                   data-on-button-text="{{ translate('turn_on') }}"
                   data-off-button-text="{{ translate('turn_off') }}">
            <span class="switcher_control"></span>
        </label>
    </form>
    <div class="k-rack__said">
        <a class="k-rack__name" dir="auto" href="{{ $page }}" title="{{ $product['name'] }}">{{ $product['name'] }}</a>
        <p><b class="k-num">{{ $money }}</b>
            @if ($product['product_type'] === 'physical')
                <span @class(['is-gone' => $product->current_stock <= 0, 'is-low' => $product->current_stock > 0 && $product->current_stock <= 20])>
                    @if ($product->current_stock <= 0){{ translate('Out_of_Stock') }}
                    @elseif ($product->current_stock <= 20){{ translate('Low_Stock') }}: <i class="k-num">{{ $product->current_stock }}</i>
                    @else{{ translate('stock') }}: <i class="k-num">{{ number_format($product->current_stock) }}</i>
                    @endif
                </span>
            @else
                <span>{{ $product['product_type'] === 'digital' ? translate('digital') : translateIfKnown(str_replace('_', ' ', $product['product_type'])) }}</span>
            @endif
        </p>
        @if ($productWiseTax)
            <p>@forelse ($product?->taxVats as $taxVat)<span>{{ $taxVat?->tax?->name }} <i class="k-num">{{ $taxVat?->tax?->tax_rate }}%</i></span>@empty<span>{{ translate('Vat/Tax') }}: {{ translate('N/A') }}</span>@endforelse</p>
        @endif
        @if($product->request_status == 0)
            <x-k.badge tone="warning">{{translate('pending')}}</x-k.badge>
        @elseif($product->request_status == 2)
            <x-k.badge tone="danger">{{translate('denied')}}</x-k.badge>
        @endif
        <div class="k-rack__do">
            <span class="k-num" title="{{ translate('Id') }}">{{ $product['id'] }}</span>
            <a class="k-round k-round--small" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{route('admin.products.update',[$product['id']])}}"><x-k.icon name="edit" :size="16" /></a>
            <a class="k-round k-round--small" title="{{ translate('barcode') }}" aria-label="{{ translate('barcode') }}" href="{{ route('admin.products.barcode', [$product['id']]) }}"><x-k.icon name="barcode" :size="16" /></a>
            <button type="button" class="k-round k-round--small delete-data" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="product-{{$product['id']}}"><x-k.icon name="trash" :size="16" /></button>
        </div>
        <form action="{{route('admin.products.delete',[$product['id']])}}" method="post" id="product-{{$product['id']}}">
            @csrf @method('delete')
        </form>
    </div>
</li>
