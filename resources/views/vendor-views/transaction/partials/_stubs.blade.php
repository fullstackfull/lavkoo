{{-- The stubs of the strip: every order whose discount the shop bore, with what it bore and for what. --}}
@php
    use App\Services\DiscountShares\WhoBoreTheDiscounts;

    $whoBore = app(WhoBoreTheDiscounts::class);
    $asked = ['search' => request('search'), 'date_type' => request('date_type'), 'from' => request('from'), 'to' => request('to')];
@endphp
<x-k.data-view class="k-report-list k-stubs-list" :title="translate('total_Transactions')" :count="number_format($expense_transactions_table->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_by_Order_ID_or_Transaction_ID')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.transaction.expense-transaction-summary-pdf', $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('download_PDF') }}</a>
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.transaction.expense-transaction-export-excel', $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    @if (count($expense_transactions_table))
        <table class="k-table k-table--folds k-lines-table k-stubs">
            <thead>
            <tr>
                <th>{{ translate('order_ID') }}</th>
                <th>{{ translate('expense_Type') }}</th>
                <th>{{ translate('transaction_Date') }}</th>
                <th>{{ translate('XID') }}</th>
                <th class="k-table__num">{{ translate('expense_Amount') }}</th>
                <th><span class="visually-hidden">{{ translate('action') }}</span></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($expense_transactions_table as $transaction)
                @php
                    $borne = $whoBore->asReported(order: $transaction);
                    $couponKind = $transaction->coupon?->coupon_type;
                    $kinds = array_filter([
                        ($transaction->coupon_discount_bearer == 'seller' || $borne['coupon']['shop'] > 0) && $couponKind ? ($couponKind == 'free_delivery' ? translate('Free_Delivery_Promotion') : ucwords(translateIfKnown(str_replace('_', ' ', $couponKind)))) : null,
                        $borne['set']['shop'] > 0 ? translate('set_discount') : null,
                        $transaction->free_delivery_bearer == 'seller' && $transaction->extra_discount_type ? ucwords(translateIfKnown(str_replace('_', ' ', $transaction->extra_discount_type))) : null,
                    ]);
                @endphp
                <tr>
                    <td class="k-cell--place"><a class="k-num" href="{{ route('vendor.orders.details', ['id' => $transaction->id]) }}">{{ $transaction->id }}</a></td>
                    <td>{{ \App\Http\Controllers\Admin\OperationalCosts\CostLabels::listed($kinds) }}</td>
                    <td><time class="k-quiet" datetime="{{ $transaction->updated_at?->toIso8601String() }}">{{ $transaction->updated_at ? dateForItsReaders($transaction->updated_at, 'j F Y, g:i A') : '' }}</time></td>
                    <td class="k-stubs__number"><span class="k-num">{{ $transaction->orderTransaction->transaction_id }}</span></td>
                    <td class="k-table__num k-cell--total">{{ orderMoney(order: $transaction, amount: $whoBore->borneBy(order: $transaction, party: 'shop') + ($transaction->free_delivery_bearer == 'seller' ? $transaction->extra_discount : 0)) }}</td>
                    <td class="k-cell--do"><a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('vendor.transaction.pdf-order-wise-expense-transaction', ['id' => $transaction->id]) }}" aria-label="{{ translate('download_PDF') }}" data-k-tip="{{ translate('download_PDF') }}"><x-k.icon name="download" :size="15" /></a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <x-k.empty :scene="$search ? 'search_none' : 'ticket'" :title="translate('no_data_found')" :text="$search ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($expense_transactions_table->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $expense_transactions_table->firstItem() }}–{{ $expense_transactions_table->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $expense_transactions_table->total() }}</span></span>
            <div>{!! $expense_transactions_table->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
