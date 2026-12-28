@extends('layouts.admin.app')

@section('title', translate('Vendor_Vat_Report'))

@section('content')
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Vendor_Vat_Report')"
            :subtitle="$startDate->translatedFormat('j F Y') . ' – ' . $endDate->translatedFormat('j F Y')" />

        <form action="{{ route('admin.report.vendor-wise-taxes') }}" method="get" class="k-tax-ask">
            <label class="k-tax-ask__who">
                <span>{{ translate('Select_Vendor') }}</span>
                <select class="custom-select" name="shop_id" data-placeholder="{{ translate('Select_Vendor') }}">
                    <option value="all" selected>{{ translate('All_Vendor') }}</option>
                    @foreach($shops as $shop)
                        <option value="{{ $shop['id'] }}" {{ request('shop_id') == $shop['id'] ? 'selected' : '' }}>
                            {{ $shop['name'] }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label class="k-tax-ask__days">
                <span>{{ translate('Date_Range') }}</span>
                <input type="text" class="js-daterangepicker_till_current form-control" name="dates" dir="ltr" autocomplete="off"
                       value="{{ $startDate?->format('m/d/Y') }} - {{ $endDate?->format('m/d/Y') }}">
            </label>
            <x-k.button type="submit" variant="primary">{{ translate('Filter') }}</x-k.button>
            <a class="k-btn k-btn--ghost" href="{{ route('admin.report.vendor-wise-taxes') }}" @if (!request()->hasAny(['shop_id', 'dates', 'search'])) hidden @endif>{{ translate('Reset') }}</a>
        </form>

        <dl class="k-pane k-moneys">
            <div class="is-count">
                <dt>{{ translate('Total_Orders') }}</dt>
                <dd class="k-num">{{ number_format($totalOrders) }}</dd>
            </div>
            <div>
                <dt>{{ translate('Total_Order_Amount') }}</dt>
                <dd class="k-num">{{ $reportMoney->printed(figures: $totalOrderAmount) }}</dd>
            </div>
            <div class="is-tax">
                <dt>{{ translate('Total_VAT_Amount') }}</dt>
                <dd class="k-num">{{ $reportMoney->printed(figures: $totalTax) }}</dd>
            </div>
        </dl>

        <x-k.data-view :title="translate('All_Vendor_Vat_List')" :count="$shopTaxList->total()"
                       :searchPlaceholder="translate('search_by_shop_or_tax')" :searchValue="request('search')">
            @if($shopTaxList->total() > 0)
                <x-slot:actions>
                    <div class="dropdown">
                        <x-k.button icon="download" data-bs-toggle="dropdown" aria-expanded="false">{{ translate('Export') }}</x-k.button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="{{ route('admin.report.vendorWiseTaxExport', ['export_type' => 'excel', request()->getQueryString()]) }}">{{ translate('Excel') }}</a></li>
                            <li><a class="dropdown-item" href="{{ route('admin.report.vendorWiseTaxExport', ['export_type' => 'csv', request()->getQueryString()]) }}">{{ translate('CSV') }}</a></li>
                        </ul>
                    </div>
                </x-slot:actions>
            @endif

            <table class="k-table k-table--folds k-taxes">
                <thead>
                <tr>
                    <th>{{ translate('Vendor_Info') }}</th>
                    <th class="k-table__num">{{ translate('Total_Order') }}</th>
                    <th class="k-table__num">{{ translate('Total_Order_Amount') }}</th>
                    <th class="k-table__num">{{ translate('VAT_Amount') }}</th>
                    <th><span class="visually-hidden">{{ translate('Action') }}</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($shopTaxList as $key => $shopTaxItem)
                    @php($shopItem = $shopTaxItem->first()->shop)
                    <tr>
                        <td class="k-cell--place k-cell--key">
                            @if($shopItem['author_type'] == 'admin')
                                <a dir="auto" href="{{ route('admin.business-settings.inhouse-shop') }}">{{ $shopItem['name'] }}</a>
                            @else
                                <a dir="auto" href="{{ route('admin.vendors.view', ['id' => $shopItem['seller_id']]) }}">{{ $shopItem['name'] }}</a>
                            @endif
                            <small><a class="k-num" dir="ltr" href="tel:{{ $shopItem['contact'] }}">{{ $shopItem['contact'] }}</a></small>
                        </td>
                        <td class="k-table__num">{{ count($shopTaxItem) }}</td>
                        <td class="k-table__num">{{ $reportMoney->printed(figures: $reportMoney->totalOf(transactions: $shopTaxItem, column: 'order_amount')) }}</td>
                        <td class="k-table__num k-taxes__sum">
                            <b>{{ $reportMoney->printed(figures: $reportMoney->totalOf(transactions: $shopTaxItem, column: 'tax')) }}</b>
                            @php($kindsOfTax = $shopTaxItem?->pluck('orderTaxes')->flatten()->groupBy('tax_on')->sortKeys())
                            <details @if ($kindsOfTax->isEmpty()) hidden @endif>
                                <summary>{{ translate('what_it_is_made_of') }}</summary>
                                @foreach($kindsOfTax as $orderTaxItemKey => $orderTaxItem)
                                    @if($orderTaxItemKey == 'basic')
                                        <h3>{{ translate('order_tax') }}</h3>
                                    @else
                                        <h3>{{ translateIfKnown(str_replace('_', ' ', $orderTaxItemKey)) }}</h3>
                                    @endif
                                    <ul>
                                        @foreach($orderTaxItem->groupBy('tax_name') as $taxItemKey => $orderTax)
                                            <li><span dir="auto">{{ $taxItemKey }}</span> <span>{{ $reportMoney->printed(figures: $reportMoney->totalOfTaxes(orderTaxes: $orderTax, transactions: $shopTaxItem)) }}</span></li>
                                        @endforeach
                                    </ul>
                                @endforeach
                            </details>
                        </td>
                        <td>
                            <div class="k-table__actions">
                                <a href="{{ route('admin.report.vendorTax', ['shop_id' => $shopItem->id , 'dates' => request('dates')]) }}" class="k-round k-round--small" data-k-tip="{{ translate('the_orders_behind_it') }}" aria-label="{{ translate('the_orders_behind_it') }}: {{ $shopItem['name'] }}"><x-k.icon name="eye" :size="17" /></a>
                                <a href="{{ route('admin.report.vendorTaxExport', ['export_type' => 'excel', 'shop_id' => $shopItem->id, request()->getQueryString()]) }}" class="k-round k-round--small" data-k-tip="{{ translate('Excel') }}" aria-label="{{ translate('Excel') }}: {{ $shopItem['name'] }}"><x-k.icon name="download" :size="17" /></a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (count($shopTaxList) === 0)
                <x-k.empty :scene="request('search') ? 'search_none' : 'receipt'" :title="request('search') ? translate('no_shop_matches_your_search') : translate('no_delivered_order_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
            @else
                <x-slot:pager><div>{!! $shopTaxList->links() !!}</div></x-slot:pager>
            @endif
        </x-k.data-view>
        <p class="k-taxes__note">{{ translate('Admin_can_also_check_inhouse_shop_tax_info_from_this_list') }}</p>
    </div>
    @include("taxmodule::6valley.offcanvas._vendor-report")
@endsection
