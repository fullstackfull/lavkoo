@extends('layouts.vendor.app')

@section('title', translate('product_Add'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/css/tags-input.min.css') }}" rel="stylesheet">
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}" rel="stylesheet">
@endpush

@section('content')
    <x-k.area name="making" script />
    <x-k.area name="matrix" script />
    <x-k.area name="shop-goods" script />
    @php $product = null; @endphp
    <div class="content container-fluid k-making" data-k-making data-k-needed="{{ translate('this_field_is_required') }}">
        <x-k.page-header :title="translate('add_New_Product')" :back="route('vendor.products.list', ['type' => 'all'])" :back-label="translate('product_list')">
            <x-slot:actions>
                @include('vendor-views.product.making._writer')
                <x-k.button variant="secondary" icon="grid" :href="route('vendor.products.product-gallery')">{{ translate('add_info_from_gallery') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        <form class="product-form form-advance-validation form-advance-file-validation" action="{{ route('vendor.products.add') }}" method="POST"
              enctype="multipart/form-data" id="product_form" novalidate="novalidate">
            @csrf
            @include('vendor-views.partials._market-of-a-new-row')
            @include('vendor-views.product.making._bench')
        </form>
    </div>
    @include('vendor-views.product.partials.ai-sidebar')
    @include('vendor-views.product.making._words')
@endsection

@push('script')
    @include('vendor-views.product.making._scripts', ['product' => null])
@endpush
