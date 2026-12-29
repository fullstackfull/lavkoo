@extends('layouts.admin.app')
@section('title', translate('product_stock'))

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('what_stands_on_the_shelves')" :subtitle="translate('product_Stock')">
            <x-slot:actions>@include('admin-views.report.product-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._who', ['named' => 'shop', 'ownShop' => 'in_house'])
            <label class="k-who" data-k-who>
                <select class="custom-select" name="category_id" id="cat_id" aria-label="{{ translate('category') }}">
                    <option value="all" {{ $category_id == 'all' ? 'selected' : '' }}>{{translate('all_category')}}</option>
                    @foreach($categories as $category)
                        <option value="{{$category['id'] }}" {{ $category_id == $category['id'] ? 'selected' : '' }}>{{ $category['default_name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="k-who k-who--order" data-k-who>
                <select class="custom-select" name="sort" aria-label="{{ translate('sort_by') }}">
                    @if ($sorting->column !== 'stock')<option selected hidden>{{ translate('last_Updated_Stock') }}</option>@endif
                    <option value="ASC" @selected($sorting->column === 'stock' && !$sorting->isTurned)>{{translate('stock_sort_by_(low_to_high)')}}</option>
                    <option value="DESC" @selected($sorting->column === 'stock' && $sorting->isTurned)>{{translate('stock_sort_by_(high_to_low)')}}</option>
                </select>
            </label>
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
        </form>

        @include('admin-views.report.partials._levels-stage')

        @include('admin-views.report.partials._stock-lines')
    </div>
@endsection
