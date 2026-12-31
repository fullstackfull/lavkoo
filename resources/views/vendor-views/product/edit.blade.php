@extends('layouts.vendor.app')

@section('title', translate(request('product-gallery')==1 ?'product_Add' :'product_Edit'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/css/tags-input.min.css') }}" rel="stylesheet">
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}" rel="stylesheet">
@endpush

@section('content')
    <x-k.area name="making" script />
    <x-k.area name="matrix" script />
    <x-k.area name="shop-goods" script />
    @php
        use App\Services\Catalog\WhyItCameBack;

        $isCopied = request('product-gallery') == 1;
        $said = $isCopied ? null : (WhyItCameBack::of(products: collect([$product]))[$product->id] ?? null);
    @endphp
    <div class="content container-fluid k-making" data-k-making data-k-needed="{{ translate('this_field_is_required') }}">
        <x-k.page-header :title="translate(request('product-gallery')==1 ?'product_Add' :'product_Edit')"
                         :back="$isCopied ? route('vendor.products.product-gallery') : route('vendor.products.view', ['id' => $product->id])"
                         :back-label="translate($isCopied ? 'product_gallery' : 'product_details')">
            <x-slot:actions>@include('vendor-views.product.making._writer')</x-slot:actions>
        </x-k.page-header>
        @if ($said)
            @include('vendor-views.product.partials._why-it-came-back', ['said' => $said])
        @endif
        @if ($change && !$isCopied)
            @include('vendor-views.product.partials._change-that-waits', ['change' => $change, 'isOnTheForm' => $isFilledWithTheChange])
        @endif
        <form class="product-form form-advance-validation form-advance-file-validation" action="{{request('product-gallery')==1?route('vendor.products.add') : route('vendor.products.update',$product->id)}}" method="post"
              enctype="multipart/form-data" id="product_form" novalidate="novalidate">
            @csrf
            <input type="hidden" name="opened_shelf" value="{{ \App\Services\Marketplace\ShelfAsTheFormOpened::of(product: $product) }}">
            @if ($isFilledWithTheChange && !$isCopied)<input type="hidden" name="waiting_change" value="{{ $change->id }}">@endif
            @includeWhen(request('product-gallery') == 1, 'vendor-views.partials._market-of-a-new-row')
            @include('vendor-views.product.making._facts')
            @include('vendor-views.product.making._bench')
        </form>
    </div>
    @include('vendor-views.product.partials.ai-sidebar')
    @include('vendor-views.product.making._words')
@endsection

@push('script')
    @include('vendor-views.product.making._scripts')
@endpush
