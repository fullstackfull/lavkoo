@extends('layouts.admin.app')

@section('title', translate('deleted_products'))

@section('content')
    <x-k.area name="shelf" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('deleted_products')" :subtitle="translate('what_was_sold_before_it_was_deleted_is_kept_here')" :back="route('admin.products.list', ['in-house'])" />

        <x-k.data-view class="k-shelf-list" :title="translate('Products')" :count="number_format($archived->total())"
                       searchName="searchValue" :searchValue="$searchValue" :searchPlaceholder="translate('search_by_Product_Name')">
            <ul class="k-kept">
                @foreach ($archived as $kept)
                    <li>
                        <img src="{{ getStorageImages(path: $kept->thumbnail_full_url, type: 'backend-product') }}" alt="" width="56" height="66" loading="lazy">
                        <div>
                            <strong><bdi>{{ $kept->name }}</bdi></strong>
                            <span><bdi dir="ltr">{{ $kept->code }}</bdi> <x-k.badge tone="neutral" :dot="false">{{ translate($kept->seller_id === null ? 'in_house' : 'vendor') }}</x-k.badge></span>
                        </div>
                        <p>{{ dateForItsReaders(date: $kept->created_at, format: 'd M Y') }}@if ($kept->by_name)<br><bdi>{{ $kept->by_name }}</bdi>@endif</p>
                        <form action="{{ route('admin.products.archive.restore', $kept->id) }}" method="post">
                            @csrf
                            <x-k.button type="submit" variant="secondary" size="sm" icon="undo">{{ translate('restore') }}</x-k.button>
                        </form>
                    </li>
                @endforeach
            </ul>

            @if ($archived->isEmpty())
                <x-k.empty scene="shelf" :title="translate($searchValue === '' ? 'no_deleted_product_is_kept' : 'no_product_found')" />
            @endif

            @if ($archived->hasPages())
                <x-slot:pager>
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $archived->firstItem() }}–{{ $archived->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($archived->total()) }}</span></span>
                    <div>{!! $archived->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection
