@extends('layouts.admin.app')

@section('title', translate('product_Preview'))

@section('content')
    @php
        $languages = webConfigList(name: 'pnc_language');
        $defaultLanguage = $languages[0] ?? getDefaultLanguage();
        // What the product is called and what is told of it in each language; where nothing was written, what the product itself says.
        $written = $product['translations']->groupBy('locale')->map(static fn ($words) => $words->pluck('value', 'key'));
        $nameIn = static fn (string $language): string => (string) ($written[$language]['name'] ?? $product['name']);
        $toldIn = static fn (string $language): string => (string) ($written[$language]['description'] ?? $product['details']);

        $imageSources = ($product->product_type === 'physical' && !empty($product->color_image) && count($product->color_images_full_url) > 0)
            ? $product->color_images_full_url
            : $product->images_full_url;
        $photographs = array_map(static fn ($photo): string => getStorageImages(path: $photo['image_name'] ?? $photo, type: 'backend-product'), array_values((array) $imageSources));
        $photographs = $photographs ?: [getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')];
    @endphp

    <x-k.area name="shelf" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('product_details')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--ghost k-btn--icon delete-data" data-id="product-{{ $product['id'] }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}"><x-k.icon name="trash" :size="18" /></button>
                <form action="{{ route('admin.products.delete', [$product['id']]) }}" method="post" id="product-{{ $product['id'] }}" class="d-none">
                    @csrf
                    @method('delete')
                </form>

                <form action="{{ route('admin.products.status-update') }}" method="post"
                      id="product-status{{ $product['id'] }}-form" class="admin-product-status-form k-lit">
                    @csrf
                    <input type="hidden" name="id" value="{{ $product['id'] }}">
                    <span class="k-lit__name">{{ translate('status') }}</span>
                    <label class="switcher" for="products-status-update-{{ $product['id'] }}">
                        <input class="switcher_input custom-modal-plugin" aria-label="{{ translate('status') }}" type="checkbox"
                               value="1" name="status"
                               id="products-status-update-{{ $product['id'] }}"
                               {{ $product['status'] == 1 ? 'checked' : '' }}
                               data-modal-type="input-change-form"
                               data-modal-form="#product-status{{ $product['id'] }}-form"
                               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-on.png') }}"
                               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-off.png') }}"
                               data-on-title="{{ translate('Want_to_Turn_ON') . ' ' . str_replace("'",'`',$product['name']) . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                               data-off-title="{{ translate('Want_to_Turn_OFF') . ' ' . str_replace("'",'`',$product['name']) . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                               data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                               data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>">
                        <span class="switcher_control"></span>
                    </label>
                </form>

                @if ($product['added_by'] == 'seller' && ($product['request_status'] == 0 || $product['request_status'] == 1))
                    <x-k.button variant="danger" icon="close" data-bs-toggle="modal" data-bs-target="#publishNoteModal">{{ translate('reject') }}</x-k.button>
                @endif
                @if ($product['request_status'] == 0)
                    <button type="button" class="k-btn k-btn--primary update-status" data-id="{{ $product['id'] }}"
                            data-redirect-route="{{ route('admin.products.list', ['vendor', 'request_status' => $product['request_status']]) }}"
                            data-message="{{ translate('want_to_approve_this_product_request') . (Session::get('direction') === 'rtl' ? '؟' : '?') }}" data-status="1"><x-k.icon name="check" :size="16" /> {{ translate('approve') }}</button>
                @endif
                <x-k.button :variant="$product['request_status'] == 0 ? 'secondary' : 'primary'" icon="edit" :href="route('admin.products.update', [$product['id']])">{{ $product['request_status'] == 1 ? translate('edit') : translate('Edit_&_Approved') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($product['added_by'] == 'seller' && $product['request_status'] == 2)
            <x-k.word tone="danger" class="k-file__denied"><b>{{ translate('denied') }}</b>
                @if (filled($product['denied_note']))
                    <span>{{ translate('Denied_Note') }}: <bdi>{{ $product['denied_note'] }}</bdi></span>
                @endif
            </x-k.word>
        @endif

        @include('admin-views.product.partials.file._thing')

        <div class="k-file__below">
            <div class="k-file__main">
                @if (!empty($product['variation']) && count(json_decode($product['variation'])) > 0)
                    @include('admin-views.product.partials.file._kinds')
                @endif

                @if (!empty($product->digitalVariation) && count($product->digitalVariation) > 0)
                    @include('admin-views.product.partials.file._files')
                @endif

                @include('admin-views.product.partials.file._said')
            </div>
            <div class="k-file__aside">
                @include('admin-views.product.partials.file._found')
                @include('admin-views.product.partials.file._facts')
            </div>
        </div>
    </div>

    @include('admin-views.product.partials.file._windows')
    <span id="get-update-status-route" data-action="{{ route('admin.products.approve-status') }}"></span>

    @include('admin-views.product.partials.modal._video-view-modal')
    @include('admin-views.product.partials.offcanvas._edit-images-offcanvas', ['product' => $product])

@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/product-view.js') }}"></script>
@endpush
