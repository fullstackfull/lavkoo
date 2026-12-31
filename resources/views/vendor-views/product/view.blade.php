@extends('layouts.vendor.app')

@section('title', translate('product_details'))

@section('content')
    @php
        use App\Services\Catalog\ProductShelf;
        use App\Services\Catalog\ShopWindow;

        $languages = webConfigList(name: 'pnc_language');
        $defaultLanguage = $languages[0] ?? getDefaultLanguage();
        // What the product is called and what is told of it in each language; where nothing was written, what the product itself says.
        $written = $product['translations']->groupBy('locale')->map(static fn ($words) => $words->pluck('value', 'key'));
        $nameIn = static fn (string $language): string => (string) ($written[$language]['name'] ?? $product['name']);
        $toldIn = static fn (string $language): string => (string) ($written[$language]['description'] ?? $product['details']);

        $imageSources = ($product->product_type === 'physical' && !empty($product->color_image) && count($product->color_images_full_url) > 0)
            ? $product->color_images_full_url
            : $product->images_full_url;
        $photographs = array_map(static fn ($photo): string => getStorageImages(path: $photo['image_name'] ?? $photo, type: 'backend-product'), array_values((array) $imageSources))
            ?: [getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')];

        $state = ShopWindow::stateOf(product: $product);
        $limit = ProductShelf::limitOf(product: $product);
        $productName = str_replace("'", '`', $product['name']);
    @endphp

    <x-k.area name="shelf" script />
    <x-k.area name="shop-goods" script />
    <div class="content container-fluid" data-k-tongues>
        <x-k.page-header :title="translate('product_details')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--ghost k-btn--icon delete-data" data-id="product-{{ $product['id'] }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="18" /></button>
                <form action="{{ route('vendor.products.delete',[$product['id']]) }}" method="post" id="product-{{ $product['id'] }}" class="d-none">
                    @csrf @method('delete')
                </form>

                <a class="k-btn k-btn--ghost k-btn--icon" href="{{ route('vendor.products.barcode', [$product['id']]) }}" title="{{ translate('barcode') }}" aria-label="{{ translate('barcode') }}"><x-k.icon name="barcode" :size="18" /></a>

                <form action="{{ route('vendor.products.status-update') }}" method="post" data-from="product-status"
                      id="product-status{{ $product['id'] }}-form" class="admin-product-status-form k-lit">
                    @csrf
                    <input type="hidden" name="id" value="{{ $product['id'] }}">
                    <span class="k-lit__name">{{ translate('on_sale_in_your_shop') }}</span>
                    <label class="switcher" title="{{ $product->request_status == 1 ? '' : translate('it_goes_on_sale_after_the_platform_approves_it') }}">
                        <input type="checkbox" class="switcher_input toggle-switch-message"
                               name="status" aria-label="{{ translate('on_sale_in_your_shop') }}"
                               id="product-status{{ $product['id'] }}" value="1"
                               {{ $product['status'] == 1 ? 'checked' : '' }}
                               {{ $product->request_status != 1 && $product['status'] != 1 ? 'disabled' : '' }}
                               data-modal-id="toggle-status-modal"
                               data-toggle-id="product-status{{ $product['id'] }}"
                               data-on-title="{{ asked(translate('Want_to_Turn_ON') . ' ' . $productName) }}"
                               data-off-title="{{ asked(translate('Want_to_Turn_OFF') . ' ' . $productName) }}"
                               data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                               data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>">
                        <span class="switcher_control"></span>
                    </label>
                </form>

                <x-k.button variant="primary" icon="edit" :href="route('vendor.products.update', [$product['id']])">{{ $state === ShopWindow::SENT_BACK ? translate('put_it_right') : translate('Edit') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($whyItCameBack)
            <div class="k-came-back">@include('vendor-views.product.partials._why-it-came-back', ['said' => $whyItCameBack])</div>
        @endif

        @if ($change)
            @include('vendor-views.product.partials._change-that-waits', ['change' => $change, 'isOnTheForm' => false])
        @endif

        @include('vendor-views.product.partials.file._counter')
        @include('vendor-views.product.partials.file._sells')

        <div class="k-file__below">
            <div class="k-file__main">
                @include('vendor-views.product.partials.file._said')
            </div>
            <div class="k-file__aside">
                @include('vendor-views.product.partials.file._found')
                @include('vendor-views.product.partials.file._facts')
            </div>
        </div>

        @include('vendor-views.product.partials.file._whole-text')
    </div>

    @if ($product['video_url'])
        @include('vendor-views.product.partials.modal._video-view-modal')
    @endif
    @include('vendor-views.product.partials.offcanvas._edit-images-offcanvas', ['product' => $product])
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/spartan-multi-image-picker.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/multiple-image-upload.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/single-image-upload.js') }}"></script>
@endpush
