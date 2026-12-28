@extends('layouts.admin.app')

@section('title', translate('brand_setup'))

@section('content')
    <x-k.area name="catalogue" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('brand_setup')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.brand.export', ['searchValue' => request('searchValue')]) }}"><x-k.icon name="download" /> {{ translate('export') }}</a>
                <a class="k-btn k-btn--primary" href="{{ route('admin.brand.add-new') }}"><x-k.icon name="plus" /> {{ translate('add_new_brand') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-vitrine">
            <header class="k-vitrine__sill">
                <p>{{ translate('brands') }}: <b class="k-num">{{ number_format($brands->total()) }}</b></p>
                <form action="{{ url()->current() }}" method="GET" role="search" class="k-search">
                    <x-k.icon name="search" :size="15" />
                    <input type="search" name="searchValue" class="k-input" value="{{ requestString('searchValue') }}" placeholder="{{ translate('search_by_brand_name') }}" aria-label="{{ translate('search_by_brand_name') }}">
                </form>
            </header>
            @if ($brands->isNotEmpty())
                <ul class="k-shopwall">@each('admin-views.brand.partials._plate', $brands, 'brand')</ul>
            @elseif (requestString('searchValue') !== '')
                <x-k.empty scene="search_none" :title="translate('no_brand_found')" :text="translate('nothing_is_called') . ' «' . requestString('searchValue') . '»'">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.brand.list') }}">{{ translate('show_all_brands') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="first_product" :title="translate('no_brand_stands_in_the_window_yet')" :text="translate('add_the_first_brand_and_then_choose_it_when_you_add_a_product')">
                    <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.brand.add-new') }}">{{ translate('add_new_brand') }}</a></x-slot:action>
                </x-k.empty>
            @endif
        </section>
        @include('admin-views.category.partials._pages', ['categories' => $brands])
    </div>

    <div class="offcanvas offcanvas-end k-brand-about" tabindex="-1" id="k-brand-about" aria-labelledby="k-brand-about-name">
        <header class="offcanvas-header"><h2 id="k-brand-about-name">{{ translate('about_the_brand') }}</h2><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button></header>
        <div class="offcanvas-body"></div>
    </div>
    @include('admin-views.brand.partials._leaving')
@endsection
