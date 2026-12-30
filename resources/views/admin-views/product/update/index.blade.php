@extends('layouts.admin.app')

@section('title', translate(request('product-gallery') == 1 ? 'product_Add' : 'product_Edit'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}" rel="stylesheet">
@endpush

@section('content')
    <x-k.area name="making" script />
    <x-k.area name="matrix" script />
    <div class="content container-fluid k-making" data-k-making data-k-needed="{{ translate('this_field_is_required') }}">
        <x-k.page-header :title="translate(request('product-gallery') == 1 ? 'product_Add' : 'product_Edit')"
                         :back="request('product-gallery') == 1 ? route('admin.products.product-gallery') : route('admin.products.view', ['addedBy' => $product['added_by'] == 'admin' ? 'in-house' : 'vendor', 'id' => $product->id])"
                         :back-label="translate(request('product-gallery') == 1 ? 'product_gallery' : 'product_details')">
            <x-slot:actions>@include('admin-views.product.making._writer')</x-slot:actions>
        </x-k.page-header>
        <x-k.bench style="--k-side: 34%">
            <form class="k-pane k-sheet product-form form-advance-validation form-advance-file-validation" enctype="multipart/form-data" id="product_form" method="POST"
                  action="{{ request('product-gallery') == 1 ? route('admin.products.add') : route('admin.products.update', $product->id) }}" novalidate="novalidate">
                @csrf
                <input type="hidden" name="opened_shelf" value="{{ \App\Services\Marketplace\ShelfAsTheFormOpened::of(product: $product) }}">
                @include('admin-views.product.making._facts')
                @include('admin-views.product.making._chapters')
                <x-k.save :making="(bool) request('product-gallery')">
                    <x-k.button variant="primary" class="product-add-requirements-check">
                        @if($product->request_status == 2)
                            {{ translate('Edit_&_Approved') }}
                        @elseif($product->request_status == 0)
                            {{ translate('Edit_&_Approved') }}
                        @else
                            {{ translate(request('product-gallery') ? 'add_product' : 'save_Changes') }}
                        @endif
                    </x-k.button>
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
    @include('admin-views.product.making._scripts')
@endpush
