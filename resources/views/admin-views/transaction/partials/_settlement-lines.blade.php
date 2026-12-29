{{-- Every settlement in the money of its own sale: what the order came to and who keeps what of it. The rest of its figures open beneath the line. --}}
@php
    $figures = [
        'total_product_amount' => translate('total_product_amount'), 'product_discount' => translate('product_discount'), 'coupon_discount' => translate('coupon_discount'), 'referral_discount' => translate('referral_Discount'),
        'discounted_amount' => translate('discounted_amount'), 'tax' => translate('VAT/TAX'), 'shipping_charge' => translate('shipping_charge'), 'edit_due_amount' => translate('Due_Amount'), 'edit_return_amount' => translate('Return_Amount'),
        'deliveryman_incentive' => translate('deliveryman_incentive'), 'admin_discount' => translate('admin_discount'), 'vendor_discount' => translate('vendor_discount'), 'admin_commission' => translate('admin_commission'),
    ];
    $asked = ['date_type'=>request('date_type'), 'seller_id'=>request('seller_id'), 'customer_id'=>request('customer_id'), 'status'=>request('status'), 'from'=>request('from'), 'to'=>request('to')] + $sorting->inTheAddress();
@endphp
<x-k.data-view class="k-report-list" :order="$sorting" :names="['number' => translate('date'), 'amount' => translate('order_amount')]" :title="translate('total_Transactions')" :count="number_format($transactions->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_by_orders_id')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.transaction.order-transaction-summary-pdf', ['search'=>$search, ...$asked]) }}"><x-k.icon name="download" :size="15" /> {{ translate('download_PDF') }}</a>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.transaction.order-transaction-export-excel', ['search'=>$search, ...$asked]) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    <table class="k-table k-table--folds k-lines-table k-settled">
        <thead>
        <tr>
            <th class="k-cell--sl">{{ translate('SL') }}</th>
            <x-k.sort :order="$sorting" by="number">{{ translate('order_id') }}</x-k.sort>
            <th>{{ translate('customer_name') }}</th>
            <th>{{ translate('payment_method') }}</th>
            <th class="k-table__num">{{ translate('admin_net_income') }}</th>
            <th class="k-table__num">{{ translate('vendor_net_income') }}</th>
            <x-k.sort :order="$sorting" by="amount" class="k-table__num">{{ translate('order_amount') }}</x-k.sort>
            <th><span class="visually-hidden">{{ translate('action') }}</span></th>
        </tr>
        </thead>
        <tbody>
        @foreach($transactionsTableData as $key => $transaction)
            <tr data-k-line>
                <td class="k-cell--sl">{{ $key }}</td>
                <td class="k-cell--place">
                    <a class="k-num" href="{{ route('admin.orders.details', ['id' => $transaction['order_id']]) }}">#{{ $transaction['order_id'] }}</a>
                    <small class="k-line-by" dir="auto" title="{{ $transaction['shop_name'] }}">{{ $transaction['shop_name'] }}</small>
                </td>
                <td>
                    @if (!$transaction['is_guest'] && $transaction['customer_id'])
                        <a class="k-quiet" dir="auto" href="{{ route('admin.customer.view',[$transaction['customer_id']]) }}">{{ $transaction['customer_name'] }}</a>
                    @elseif($transaction['is_guest'])
                        {{ translate('guest_customer') }}
                    @else
                        <span class="k-quiet">{{translate('not_found')}}</span>
                    @endif
                </td>
                <td>
                    <span class="k-line-paid">{{ ucwords(translateIfKnown(str_replace('_',' ', $transaction['payment_method']))) }}
                        <small><i @class(['k-mark', 'k-mark--delivered' => $transaction['payment_status'] == 'disburse', 'k-mark--waiting' => $transaction['payment_status'] != 'disburse']) aria-hidden="true"></i>{{ translate(str_replace('_',' ', $transaction['payment_status'])) }}</small></span>
                </td>
                <td class="k-table__num" @if (!(float) $transaction['admin_net_income']) data-k-nothing @endif>{{ orderMoney(order: $transaction, amount: $transaction['admin_net_income']) }}</td>
                <td class="k-table__num" @if (!(float) $transaction['vendor_net_income']) data-k-nothing @endif>{{ orderMoney(order: $transaction, amount: $transaction['vendor_net_income']) }}</td>
                <td class="k-table__num k-cell--total">{{ orderMoney(order: $transaction, amount: $transaction['order_amount']) }}</td>
                <td class="k-cell--do">
                    <span class="k-line-do">
                        <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('admin.transaction.pdf-order-wise-transaction', ['order_id'=> $transaction['order_id']]) }}" aria-label="{{ translate('download_PDF') }}" data-k-tip="{{ translate('download_PDF') }}"><x-k.icon name="download" :size="15" /></a>
                        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon k-line-open" data-k-line-open aria-expanded="false" aria-controls="settled-{{ $transaction['order_id'] }}" aria-label="{{ translate('all_figures_of_this_order') }}" data-k-tip="{{ translate('all_figures_of_this_order') }}"><x-k.icon name="chevron-down" :size="15" /></button>
                    </span>
                </td>
            </tr>
            <tr class="k-line-more" id="settled-{{ $transaction['order_id'] }}" hidden>
                <td colspan="8">
                    <dl>
                        @foreach ($figures as $name => $words)
                            <div @if (!(float) $transaction[$name]) data-k-nothing @endif><dt>{{ $words }}</dt><dd dir="ltr">{{ orderMoney(order: $transaction, amount: $transaction[$name]) }}</dd></div>
                        @endforeach
                        <div><dt>{{ translate('delivered_by') }}</dt><dd>{{ $transaction['delivered_by'] ? translateIfKnown($transaction['delivered_by']) : translate('not_found') }}</dd></div>
                    </dl>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if(count($transactions)==0)
        <x-k.empty scene="receipt" :title="translate('no_data_found')" :text="$search ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($transactions->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">
                {{ translate('showing') }}
                <span class="k-num">{{ $transactions->firstItem() }}–{{ $transactions->lastItem() }}</span>
                {{ translate('of') }} <span class="k-num">{{ $transactions->total() }}</span>
            </span>
            <div>{!! $transactions->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
