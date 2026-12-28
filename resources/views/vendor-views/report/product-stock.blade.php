@extends('layouts.vendor.app')
@section('title', translate('products_Stock'))

@section('content')
    <x-k.area name="reports" script />
    <x-k.area name="shop-books" />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('products_Stock')" :subtitle="translate('each_bottle_is_as_full_as_the_shelf')">
            <x-slot:actions>@include('vendor-views.report.product-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <div class="k-shelf-ask">
            @include('vendor-views.report.partials._shelf-counts')
            <form action="{{ url()->current() }}" id="form-data" method="GET" class="k-report-ask">
                @if ($search)<input type="hidden" name="search" value="{{ $search }}">@endif
                <label class="k-who" data-k-who>
                    <select class="custom-select" name="category_id" id="cat_id" aria-label="{{ translate('category') }}">
                        <option value="all" @selected($category_id == 'all')>{{ translate('all_category') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category['id'] }}" @selected($category_id == $category['id'])>{{ $category['default_name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="k-who k-who--order" data-k-who>
                    <select class="custom-select" name="sort" aria-label="{{ translate('sort_by') }}">
                        <option value="ASC" @selected($sort == 'ASC')>{{ translate('stock_sort_by_(low_to_high)') }}</option>
                        <option value="DESC" @selected($sort == 'DESC')>{{ translate('stock_sort_by_(high_to_low)') }}</option>
                    </select>
                </label>
                <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
            </form>
        </div>

        @include('vendor-views.report.partials._shelves')
    </div>
@endsection
