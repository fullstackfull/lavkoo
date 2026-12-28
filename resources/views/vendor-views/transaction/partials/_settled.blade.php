{{-- Every settled order in the money of its own sale: what was paid, what the platform took, what stays. The rest of its figures open beneath the line. --}}
@php
    $figures = [
        'total_product_amount' => translate('total_product_amount'), 'product_discount' => translate('product_discount'), 'coupon_discount' => translate('coupon_discount'), 'referral_discount' => translate('referral_Discount'),
        'discounted_amount' => translate('discounted_amount'), 'tax' => translate('VAT/TAX'), 'shipping_charge' => translate('shipping_charge'), 'deliveryman_incentive' => translate('deliveryman_incentive'),
        'admin_discount' => translate('admin_discount'), 'vendor_discount' => translate('vendor_discount'),
    ];
    $asked = ['date_type' => request('date_type'), 'customer_id' => request('customer_id'), 'status' => request('status'), 'from' => request('from'), 'to' => request('to'), 'search' => request('search')];
@endphp
<x-k.data-view class="k-report-list" :title="translate('total_Transactions')" :count="number_format($transactions->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_by_orders_id_or_transaction_id')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.transaction.order-transaction-summary-pdf', $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('download_PDF') }}</a>
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.transaction.order-transaction-export-excel', ['customer_id' => request('customer_id') ?? 'all'] + $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    @if (count($transactions))
        <table class="k-table k-table--folds k-lines-table k-settled k-book-lines">
            <thead>
            <tr>
                <th>{{ translate('order_id') }}</th>
                <th>{{ translate('customer_name') }}</th>
                <th>{{ translate('payment_method') }}</th>
                <th class="k-table__num">{{ translate('order_amount') }}</th>
                <th class="k-table__num">{{ translate('admin_commission') }}</th>
                <th class="k-table__num">{{ translate('vendor_net_income') }}</th>
                <th><span class="visually-hidden">{{ translate('action') }}</span></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($transactionsTableData as $transaction)
                <tr data-k-line style="--k-share: {{ $transaction['order_amount'] > 0 ? round(min(1, max(0, $transaction['vendor_net_income'] / $transaction['order_amount'])) * 100, 1) : 0 }}">
                    <td class="k-cell--place"><a class="k-num" href="{{ route('vendor.orders.details', $transaction['order_id']) }}">#{{ $transaction['order_id'] }}</a></td>
                    <td>
                        @if (!$transaction['is_guest'] && $transaction['customer_id'])
                            <span dir="auto">{{ $transaction['customer_name'] }}</span>
                        @elseif ($transaction['is_guest'])
                            {{ translate('guest_customer') }}
                        @else
                            <span class="k-quiet">{{ translate('not_found') }}</span>
                        @endif
                    </td>
                    <td><span class="k-line-paid">{{ ucwords(translateIfKnown(str_replace('_', ' ', $transaction['payment_method']))) }}
                        <small><i @class(['k-mark', 'k-mark--delivered' => $transaction['payment_status'] == 'disburse', 'k-mark--waiting' => $transaction['payment_status'] != 'disburse']) aria-hidden="true"></i>{{ match ($transaction['payment_status']) { 'disburse' => translate('settled_already'), 'hold' => translate('still_to_be_settled'), default => translate(str_replace('_', ' ', $transaction['payment_status'])) } }}</small></span></td>
                    <td class="k-table__num">{{ orderMoney(order: $transaction, amount: $transaction['order_amount']) }}</td>
                    <td class="k-table__num" @if (!(float) $transaction['admin_commission']) data-k-nothing @endif>{{ orderMoney(order: $transaction, amount: $transaction['admin_commission']) }}</td>
                    <td @class(['k-table__num k-cell--total k-cell--stays', 'is-below' => $transaction['vendor_net_income'] < 0])>{{ orderMoney(order: $transaction, amount: $transaction['vendor_net_income']) }}</td>
                    <td class="k-cell--do">
                        <span class="k-line-do">
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('vendor.transaction.pdf-order-wise-transaction', ['order_id' => $transaction['order_id']]) }}" aria-label="{{ translate('download_PDF') }}" data-k-tip="{{ translate('download_PDF') }}"><x-k.icon name="download" :size="15" /></a>
                            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon k-line-open" data-k-line-open aria-expanded="false" aria-controls="settled-{{ $transaction['order_id'] }}" aria-label="{{ translate('all_figures_of_this_order') }}" data-k-tip="{{ translate('all_figures_of_this_order') }}"><x-k.icon name="chevron-down" :size="15" /></button>
                        </span>
                    </td>
                </tr>
                <tr class="k-line-more" id="settled-{{ $transaction['order_id'] }}" hidden>
                    <td colspan="7">
                        <dl>
                            @foreach ($figures as $name => $words)
                                <div @if (!(float) $transaction[$name]) data-k-nothing @endif><dt>{{ $words }}</dt><dd>{{ orderMoney(order: $transaction, amount: $transaction[$name]) }}</dd></div>
                            @endforeach
                            <div><dt>{{ translate('delivered_by') }}</dt><dd>{{ $transaction['delivered_by'] ? translateIfKnown($transaction['delivered_by']) : translate('not_found') }}</dd></div>
                        </dl>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <x-k.empty :scene="$search ? 'search_none' : 'receipt'" :title="translate('no_data_found')" :text="$search ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($transactions->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $transactions->firstItem() }}–{{ $transactions->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $transactions->total() }}</span></span>
            <div>{!! $transactions->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
