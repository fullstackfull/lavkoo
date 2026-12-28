@extends('layouts.admin.app')
@section('title', translate('wish_listed_products'))

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('what_is_wished_for_most')" :subtitle="translate('wish_Listed_Products')">
            <x-slot:actions>@include('admin-views.report.product-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._who', ['named' => 'shop', 'ownShop' => 'in_house'])
            <label class="k-who k-who--order" data-k-who>
                <select class="custom-select" name="sort" aria-label="{{ translate('sort_by') }}">
                    @if ($sorting->column !== 'wishes')<option selected hidden>{{ translate('added_date') }}</option>@endif
                    <option value="DESC" @selected($sorting->column === 'wishes' && $sorting->isTurned)>{{translate('wishlist_sort_by_(high_to_low)')}}</option>
                    <option value="ASC" @selected($sorting->column === 'wishes' && !$sorting->isTurned)>{{translate('wishlist_sort_by_(low_to_high)')}}</option>
                </select>
            </label>
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
        </form>

        @include('admin-views.report.partials._wishes-stage')

        @include('admin-views.report.partials._wish-lines')
    </div>
@endsection
