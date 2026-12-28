@extends('layouts.admin.app')

@section('title', translate('Products_&_Channels'))

@section('content')
    <x-k.area name="channels" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Products_&_Channels')" :subtitle="translate('products_and_channels_subtitle')" />
        @include('admin-views.sales-channels.partials._way', ['here' => 'products'])

        <form method="GET" action="{{ route('admin.sales-channels.products.index') }}" class="k-sift k-sift--open">
            <div class="k-sift__first">
                <label class="k-sift__find"><x-k.icon name="search" :size="19" /><input type="search" id="filter-q" name="q" value="{{ $filters['q'] }}" aria-label="{{ translate('search') }}" placeholder="{{ translate('sku_barcode_or_title') }}"></label>
                <select class="form-select" id="filter-account" name="account" aria-label="{{ translate('channel_account') }}">
                    <option value="">{{ translate('all_accounts') }}</option>
                    @foreach ($accounts as $account)
                        <option value="{{ $account->id }}" @selected($filters['account'] === $account->id)>{{ $account->name }}</option>
                    @endforeach
                </select>
                <select class="form-select" id="filter-status" name="status" aria-label="{{ translate('status') }}">
                    <option value="">{{ translate('every_status') }}</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $labels->listingStatus($status) }}</option>
                    @endforeach
                </select>
                <label class="k-sift__mark" for="filter-unlinked"><input type="checkbox" id="filter-unlinked" name="unlinked" value="1" @checked($filters['unlinked'])><span>{{ translate('only_unlinked') }}</span></label>
                <x-k.button type="submit" variant="primary">{{ translate('filter') }}</x-k.button>
                @if (array_filter($filters))<a class="k-sift__none" href="{{ route('admin.sales-channels.products.index') }}">{{ translate('reset') }}</a>@endif
            </div>
        </form>

        @if ($listings->isEmpty())
            @if (array_filter($filters))
                <x-k.empty scene="search_none" :title="translate('no_listing_matches_the_filters')" :text="translate('no_listing_matches_the_filters_help')">
                    <x-slot:action><x-k.button :href="route('admin.sales-channels.products.index')">{{ translate('reset') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="rings_apart" :title="translate('no_listings_read_yet')" :text="translate('no_listings_read_yet_help')">
                    <x-slot:action><x-k.button variant="primary" :href="route('admin.sales-channels.index')">{{ translate('Channels_Hub') }}</x-k.button></x-slot:action>
                </x-k.empty>
            @endif
        @else
            <div class="k-couples">
                <p class="k-couples__sides" aria-hidden="true"><b>{{ translate('on_the_channel') }}</b><b>{{ translate('our_product') }}</b></p>
                @foreach ($listings as $listing)
                    @include('admin-views.sales-channels.partials._listing-row')
                @endforeach
            </div>
            @if ($listings->hasPages())<div class="mt-4">{{ $listings->links() }}</div>@endif
            <p class="k-underword">{{ translate('listing_linking_rules') }}</p>
        @endif
    </div>
@endsection
