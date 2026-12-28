@extends('layouts.admin.app')

@section('title', translate('product_Add'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}" rel="stylesheet">
@endpush

@section('content')
    <x-k.area name="making" script />
    <x-k.area name="matrix" script />
    @php $product = null; @endphp
    <div class="content container-fluid k-making" data-k-making data-k-needed="{{ translate('this_field_is_required') }}">
        <x-k.page-header :title="translate('Add_New_Product')" :back="route('admin.products.list', ['type' => 'in-house'])" :back-label="translate('products')">
            <x-slot:actions>
                @include('admin-views.product.making._writer')
                <x-k.button variant="secondary" icon="grid" :href="route('admin.products.product-gallery')">{{ translate('add_info_from_gallery') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>
        <x-k.bench style="--k-side: 34%">
            <form class="k-pane k-sheet product-form form-advance-validation form-advance-file-validation" action="{{ route('admin.products.store') }}" method="POST"
                  enctype="multipart/form-data" id="product_form" data-ajax="true" novalidate="novalidate">
                @csrf
                @include('admin-views.product.making._chapters')
                <x-k.save :making="true">
                    <x-k.button type="reset" id="reset-btn" variant="ghost">{{ translate('reset') }}</x-k.button>
                    <x-k.button variant="primary" class="product-add-requirements-check">{{ translate('add_product') }}</x-k.button>
                </x-k.save>
            </form>
            <x-slot:side>
                @include('admin-views.product.making._stage')
                <x-k.contents of="product_form" />
            </x-slot:side>
        </x-k.bench>
    </div>
    @include('admin-views.product.partials.ai-sidebar')
    @include('admin-views.product.making._words')
@endsection

@push('script')
    @include('admin-views.product.making._scripts', ['product' => null])
@endpush
