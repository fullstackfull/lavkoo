@extends('layouts.admin.app')

@section('title', translate('customer_settings'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')
        @php
            $walletStatus = getWebConfig(name: 'wallet_status');
            $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');
            $refEarningStatus = getWebConfig(name: 'ref_earning_status');
            $referralEarningDiscountData = getWebConfig('ref_earning_customer');
            $moneyOfTheShop = getCurrencySymbol(type: 'default');
            $onePieceOfMoney = setCurrencySymbol(amount: usdToDefaultCurrency(amount: 1), currencyCode: getCurrencyCode());
        @endphp
        <span id="get-minimum-amount-message" data-error="{{ translate('minimum_amount_can_not_be_greater_than_maximum_amount') }}" hidden></span>

        <form class="k-openform" data-k-bench action="{{ route('admin.business-settings.customer-settings') }}" method="post" id="update-settings">
            @csrf
            <div class="k-pouchpage">
                @include('admin-views.customer.customer-settings._pouch')
                <div class="k-pouchpage__rules">
                    @include('admin-views.customer.customer-settings._purse')
                    @include('admin-views.customer.customer-settings._points')
                    @include('admin-views.customer.customer-settings._friend')
                </div>
            </div>
            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('Reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>
    @include('layouts.admin.partials.offcanvas._customer-settings')
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/business-setting.js') }}"></script>
@endpush
