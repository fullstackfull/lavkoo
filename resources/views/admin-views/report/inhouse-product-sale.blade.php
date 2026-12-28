@extends('layouts.admin.app')
@section('title', translate('inhouse_product_sale Report'))

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('what_did_our_own_shop_sell')" :subtitle="translate('inhouse_sale')" />

        <form class="k-report-ask" method="GET" action="{{ url()->current() }}">
            <label class="k-who" data-k-who>
                <select class="custom-select" name="category_id" aria-label="{{ translate('category') }}">
                    <option value="all">{{ translate('all_category') }}</option>
                    @foreach($categories as $category)
                        <option value="{{$category['id'] }}" {{request('category_id')==$category['id']? 'selected': ''}}>{{$category['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
        </form>

        @include('admin-views.report.partials._palette-stage')

        @include('admin-views.report.partials._own-lines')
    </div>
@endsection
