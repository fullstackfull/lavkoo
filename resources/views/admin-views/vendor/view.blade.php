@extends('layouts.admin.app')

@section('title', $seller?->shop->name ?? translate('shop_Name'))

@section('content')
    <x-k.area name="shops" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('the_file_of_a_shop')" :back="route('admin.vendors.vendor-list')" :backLabel="translate('vendor_List')" />
        @include('admin-views.vendor.partials._ways', ['part' => 'overview'])
        @include('admin-views.vendor.partials._facade')

        @if ($seller['status'] != 'pending')
            <p class="k-pavement">
                <a href="{{ route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'product']) }}">{{ translate('products') }} <b class="k-num">{{ number_format($seller->product_count) }}</b></a>
                <a href="{{ route('admin.vendors.view', ['id' => $seller['id'], 'tab' => 'order']) }}">{{ translate('orders') }} <b class="k-num">{{ number_format($seller->orders_count) }}</b></a>
                @include('admin-views.vendor.partials._markets', ['sells' => $sells, 'named' => true])
            </p>
        @endif

        <div class="k-dossier">
            @if ($seller['status'] != 'pending' && !app(\App\Services\Staff\StaffCountryScope::class)->restricts())
                @include('admin-views.vendor.partials._wallet', ['title' => translate('vendor_Wallet')])
            @endif
            @include('admin-views.vendor.partials._papers')
            @if ($seller['status']!="pending")
                @include('admin-views.vendor.partials._bank')
                @include('admin-views.vendor.partials._liked')
            @endif
        </div>
    </div>
@endsection
