@extends('layouts.admin.app')

@section('title', translate('VAT_Details') . ' ' . $shop['name'])

@section('content')
    <x-k.area name="delivery" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('VAT_Details') . ' ' . $shop['name']"
            :subtitle="$startDate->translatedFormat('j F Y') . ' – ' . $endDate->translatedFormat('j F Y')"
            :back="route('admin.report.vendor-wise-taxes', array_filter(['dates' => requestString('dates')]))" :backLabel="translate('Back_to_List')" />

        <dl class="k-pane k-moneys">
            <div>
                <dt>{{ translate('Total_Order_Amount') }}</dt>
                <dd class="k-num">{{ $reportMoney->printed(figures: $totalOrderAmount) }}</dd>
            </div>
            <div class="is-tax">
                <dt>{{ translate('Total_VAT_Amount') }}</dt>
                <dd class="k-num">{{ $reportMoney->printed(figures: $totalTax) }}</dd>
            </div>
        </dl>

        <x-k.data-view :title="translate('all_Vat_List')" :count="$orderTransactions->total()"
                       :searchPlaceholder="translate('search_by_order_or_tax')" :searchValue="request('search')">
            @if($orderTransactions->total() > 0)
                <x-slot:actions>
                    <div class="dropdown">
                        <x-k.button icon="download" data-bs-toggle="dropdown" aria-expanded="false">{{ translate('Export') }}</x-k.button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="{{ route('admin.report.vendorTaxExport', ['export_type' => 'excel', 'shop_id' => $shop->id, request()->getQueryString()]) }}">{{ translate('Excel') }}</a></li>
                            <li><a class="dropdown-item" href="{{ route('admin.report.vendorTaxExport', ['export_type' => 'csv', 'shop_id' => $shop->id, request()->getQueryString()]) }}">{{ translate('CSV') }}</a></li>
                        </ul>
                    </div>
                </x-slot:actions>
            @endif

            <table class="k-table k-table--folds k-taxes">
                <thead>
                <tr>
                    <th>{{ translate('Order_ID') }}</th>
                    <th class="k-table__num">{{ translate('Order_Amount') }}</th>
                    <th>{{ translate('VAT_Type') }}</th>
                    <th class="k-table__num">{{ translate('VAT_Amount') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($orderTransactions as $key => $orderTransaction)
                    <tr>
                        <td class="k-cell--place k-cell--key">
                            <a class="k-num" target="_blank" href="{{ route('admin.orders.details', ['id' => $orderTransaction['order_id']]) }}">{{ '#'.$orderTransaction['order_id'] }}</a>
                            <small>{{ $orderTransaction?->order?->created_at?->translatedFormat('j F Y') ?? '–' }}</small>
                        </td>
                        <td class="k-table__num">{{ orderMoney(order: $reportMoney->recordOf(transaction: $orderTransaction), amount: $orderTransaction['order_amount']) }}</td>
                        <td>
                            @if($orderTransaction?->order?->tax_model == 'include')
                                {{ translate('Tax_Included') }}
                            @else
                                {{ translate($orderTransaction?->orderTaxes?->first()?->tax_type ?? 'Order_Wise') }}
                            @endif
                        </td>
                        <td class="k-table__num k-taxes__sum">
                            <b>
                                @if(count($orderTransaction?->orderTaxes) > 0)
                                    {{ orderMoney(order: $reportMoney->recordOf(transaction: $orderTransaction), amount: $orderTransaction?->orderTaxes?->sum('tax_amount')) }}
                                @else
                                    {{ orderMoney(order: $reportMoney->recordOf(transaction: $orderTransaction), amount: $orderTransaction?->order?->total_tax_amount) }}
                                @endif
                            </b>
                            <ul @if (count($orderTransaction?->orderTaxes) < 2) hidden @endif>
                                @foreach($orderTransaction?->orderTaxes->groupBy('tax_on')->sortKeys() as $orderTaxItemKey => $orderTaxItem)
                                    @foreach($orderTaxItem->groupBy('tax_name') as $taxItemKey => $sameTax)
                                        <li>
                                            <span dir="auto">{{ $taxItemKey }}@if($orderTaxItemKey != 'basic') ({{ translateIfKnown(str_replace('_', ' ', $orderTaxItemKey)) }})@endif</span>
                                            <span>{{ $taxLines[$orderTransaction['id']][$orderTaxItemKey . '|' . $taxItemKey] }}</span>
                                        </li>
                                    @endforeach
                                @endforeach
                            </ul>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (count($orderTransactions) === 0)
                <x-k.empty :scene="request('search') ? 'search_none' : 'receipt'" :title="translate('no_order_found')" :text="request('search') ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
            @else
                <x-slot:pager><div>{!! $orderTransactions->links() !!}</div></x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection
