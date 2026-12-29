@extends('layouts.admin.app')

@section('title', translate('what_the_rider_earned') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    @php
        $states = ['pending' => translate('pending'), 'confirmed' => translate('confirmed'), 'processing' => translate('packaging'), 'out_for_delivery' => translate('out_for_delivery'), 'delivered' => translate('delivered'), 'canceled' => translate('canceled')];
    @endphp
    <x-k.area name="team" script />

    <div class="content container-fluid">
        @include('admin-views.delivery-man.partials._head')

        <div class="k-riders-file">
            @include('admin-views.delivery-man.partials._pass')
            <div class="k-riders-file__page">
                @include('admin-views.delivery-man.pages-inline-menu')

                @unless (app(\App\Services\Staff\StaffCountryScope::class)->restricts())
                    <dl class="k-fees">
                        <div class="is-lead">
                            <dt>{{ translate('total_Earning') }}</dt>
                            <dd class="k-num">{{ riderMoneyOfEach(account: $riderAccount ?? null, figure: 'total_earn') ?? ($totalEarn ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $totalEarn), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode())) }}</dd>
                        </div>
                        <div>
                            <dt>{{ translate('withdrawable_balance') }} <button type="button" class="k-help" data-k-tip="{{ translate('the_delivery_man_can_request_to_withdraw_this_amount') }}" aria-label="{{ translate('the_delivery_man_can_request_to_withdraw_this_amount') }}">?</button></dt>
                            <dd class="k-num">{{ riderMoneyOfEach(account: $riderAccount ?? null, figure: 'withdrawable_balance') ?? ($withdrawalableBalance <= 0 ? setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: usdToDefaultCurrency(amount: $withdrawalableBalance), currencyCode: getCurrencyCode())) }}</dd>
                        </div>
                        <div>
                            <dt>{{ translate('already_withdrawn') }}</dt>
                            <dd class="k-num">{{ riderMoneyOfEach(account: $riderAccount ?? null, figure: 'total_withdraw') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->total_withdraw), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode())) }}</dd>
                        </div>
                        <div>
                            <dt>{{ translate('cash_in_hand') }}</dt>
                            <dd class="k-num">{{ riderMoneyOfEach(account: $riderAccount ?? null, figure: 'cash_in_hand') ?? ($deliveryMan->wallet ? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $deliveryMan->wallet->cash_in_hand), currencyCode: getCurrencyCode()) : setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode())) }}</dd>
                        </div>
                    </dl>
                @endunless

                <section class="k-card k-view">
                    <div class="k-view__toolbar">
                        <h3 class="k-card__title">{{ translate('every_order_and_what_it_brought_them') }} <span class="k-tab__count k-num" id="row-count">{{ $orders->total() }}</span></h3>
                        <form action="" method="GET" class="k-view__toolbar-grow" role="search">
                            <div class="k-search">
                                <x-k.icon name="search" :size="15" />
                                <input id="datatableSearch_" type="search" name="searchValue" class="k-input" placeholder="{{ translate('search_by_order_no') }}"
                                       aria-label="{{ translate('search_by_order_no') }}" value="{{ requestString('searchValue') }}">
                            </div>
                        </form>
                        <div class="k-row">
                            <a class="k-btn k-btn--ghost earning-file-export-btn" data-base="{{ route('admin.delivery-man.order-history-log-export', ['id' => $deliveryMan->id, 'type' => 'earn', 'searchValue' => request('searchValue')]) }}"
                               href="{{ route('admin.delivery-man.order-history-log-export', ['id' => $deliveryMan->id, 'type' => 'earn', 'searchValue' => request('searchValue')]) }}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a>
                        </div>
                    </div>
                    <div class="k-asked-of earning-order-history">
                        <fieldset id="status">
                            <legend>{{ translate('order_status') }}</legend>
                            @foreach ($states as $state => $stateName)
                                <label class="k-quick"><input type="checkbox" value="{{ $state }}"><span>{{ $stateName }}</span></label>
                            @endforeach
                        </fieldset>
                        <fieldset id="payment">
                            <legend>{{ translate('payment_status') }}</legend>
                            <label class="k-quick"><input type="checkbox" value="paid"><span>{{ translate('paid') }}</span></label>
                            <label class="k-quick"><input type="checkbox" value="unpaid"><span>{{ translate('unpaid') }}</span></label>
                        </fieldset>
                    </div>
                    <div id="status-wise-view">
                        @include('admin-views.delivery-man.earning-statement._table')
                    </div>
                </section>
            </div>
        </div>
    </div>
    <span id="get-filter-route" data-action="{{ route('admin.delivery-man.order-wise-earning-list-by-filter', array_filter(['id' => $deliveryMan['id'], 'searchValue' => requestString('searchValue')])) }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/deliveryman.js') }}"></script>
@endpush
