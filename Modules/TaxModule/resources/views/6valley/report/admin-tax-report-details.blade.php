@extends('layouts.admin.app')

@section('title', translate('Tax_Report') . ' ' . translate($taxSource))

@section('content')
    <x-k.area name="delivery" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Tax_Report') . ' ' . translate($taxSource)"
            :subtitle="$startDate->translatedFormat('j F Y') . ' – ' . $endDate->translatedFormat('j F Y')"
            :back="route('admin.report.get-tax-report', request()->except(['source', 'totalTaxAmount', 'search', 'page']))" />

        <dl class="k-pane k-moneys">
            <div class="is-count">
                <dt>{{ translate('Total_Order') }}</dt>
                <dd class="k-num">{{ number_format($totalOrderCount) }}</dd>
            </div>
            <div>
                <dt>{{ translate('Total_Order_Amount') }}</dt>
                <dd class="k-num">{{ $reportMoney->printed(figures: $totalOrderAmount) }}</dd>
            </div>
            <div>
                @if($taxSource == 'admin_commission')
                    <dt>{{ translate('Total_Commission') }}</dt>
                @else
                    <dt>{{ translate('delivery_charge') }}</dt>
                @endif
                <dd class="k-num">{{ $reportMoney->printed(figures: $totalAmount) }}</dd>
            </div>
            <div class="is-tax">
                <dt>{{ translate('Total_Tax_Amount') }}</dt>
                <dd class="k-num">{{ $reportMoney->printed(figures: $totalTaxAmount) }}</dd>
            </div>
        </dl>

        <x-k.data-view :title="translate('Order_List')" :count="number_format($transactions->total())"
                       :searchPlaceholder="translate('Search_by_Order_Id,_Transaction_Id')" :searchValue="request('search')">
            <x-slot:actions>
                <div class="dropdown">
                    <x-k.button icon="download" data-bs-toggle="dropdown" aria-expanded="false">{{ translate('Export') }}</x-k.button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="{{ route('admin.report.getTaxDetailsExport', ['source'=> $taxSource ,'export_type' => 'excel', request()->getQueryString()]) }}">{{ translate('Excel') }}</a></li>
                        <li><a class="dropdown-item" href="{{ route('admin.report.getTaxDetailsExport', ['source'=> $taxSource ,'export_type' => 'csv', request()->getQueryString()]) }}">{{ translate('CSV') }}</a></li>
                    </ul>
                </div>
            </x-slot:actions>

            <table class="k-table k-table--folds k-taxes">
                <thead>
                <tr>
                    <th>{{ translate('Order') }}</th>
                    <th>{{ translate('Transaction') }}</th>
                    @if($taxSource == 'admin_commission')
                        <th class="k-table__num">{{ translate('Commission') }}</th>
                    @else
                        <th class="k-table__num">{{ translate('Delivery_Charge') }}</th>
                    @endif
                    <th class="k-table__num">{{ translate('Total_Tax') }} (<span class="k-num">{{ $taxRates->sum('tax_rate') }}%</span>)</th>
                </tr>
                </thead>
                <tbody>
                @foreach($transactions as $key => $transaction)
                    <tr>
                        <td class="k-cell--place k-cell--key">
                            <a class="k-num" href="{{ route('admin.orders.details', ['id' => $transaction['order_id']]) }}" target="_blank">{{ '#'.$transaction['order_id'] }}</a>
                            <small class="k-num">{{ orderMoney(order: $reportMoney->recordOf(transaction: $transaction), amount: $transaction['order_amount']) }}</small>
                        </td>
                        <td>
                            <span class="k-num">{{ Str::upper($transaction['transaction_id']) }}</span>
                            <small>{{ $transaction['created_at']?->translatedFormat('j F Y') }}</small>
                        </td>
                        <td class="k-table__num">
                            @if($taxSource == 'admin_commission')
                                {{ orderMoney(order: $reportMoney->recordOf(transaction: $transaction), amount: $transaction['admin_commission']) }}
                            @else
                                {{ orderMoney(order: $reportMoney->recordOf(transaction: $transaction), amount: $transaction['delivery_charge']) }}
                            @endif
                        </td>
                        <td class="k-table__num k-taxes__sum">
                            <b>
                                @if($taxSource == 'admin_commission')
                                    {{ orderMoney(order: $reportMoney->recordOf(transaction: $transaction), amount: ($transaction['admin_commission'] * $taxRates->sum('tax_rate')) / 100) }}
                                @else
                                    {{ orderMoney(order: $reportMoney->recordOf(transaction: $transaction), amount: ($transaction['delivery_charge'] * $taxRates->sum('tax_rate')) / 100) }}
                                @endif
                            </b>
                            <ul @if (count($taxRates) < 2) hidden @endif>
                                @foreach($taxRates as $taxRate)
                                    <li><span dir="auto">{{ $taxRate['name'] }} ({{ $taxRate['tax_rate'] }}%)</span> <span>{{ $taxLines[$transaction['id']][$taxRate['id']] }}</span></li>
                                @endforeach
                            </ul>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (count($transactions) === 0)
                <x-k.empty :scene="request('search') ? 'search_none' : 'receipt'" :title="translate('no_order_found')" :text="request('search') ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
            @else
                <x-slot:pager><div>{!! $transactions->links() !!}</div></x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
@endsection
