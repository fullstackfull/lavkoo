{{-- Every order the platform paid a part of: how much, for what, and in the money of that order. --}}
@php
    use App\Services\DiscountShares\WhoBoreTheDiscounts;

    $whoBore = app(WhoBoreTheDiscounts::class);
    $asked = ['search'=>request('search'), 'date_type'=>request('date_type'), 'from'=>request('from'), 'to'=>request('to')] + $sorting->inTheAddress();
@endphp
<x-k.data-view class="k-report-list" :order="$sorting" :names="['number' => translate('order_ID'), 'date' => translate('transaction_Date'), 'expense' => translate('expense_Amount')]" :title="translate('total_Transactions')" :count="number_format($expenseTransactionsTable->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_by_Order_ID_or_Transaction_ID')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.transaction.expense-transaction-summary-pdf', $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('download_PDF') }}</a>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.transaction.expense-transaction-export-excel', $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    <table class="k-table k-table--folds k-lines-table k-expenses">
        <thead>
        <tr>
            <th class="k-cell--sl">{{ translate('SL') }}</th>
            <x-k.sort :order="$sorting" by="number">{{ translate('order_ID') }}</x-k.sort>
            <th>{{ translate('XID') }}</th>
            <x-k.sort :order="$sorting" by="date">{{ translate('transaction_Date') }}</x-k.sort>
            <th>{{ translate('expense_Type') }}</th>
            <x-k.sort :order="$sorting" by="expense" class="k-table__num">{{ translate('expense_Amount') }}</x-k.sort>
            <th><span class="visually-hidden">{{ translate('action') }}</span></th>
        </tr>
        </thead>
        <tbody>
        @foreach($expenseTransactionsTable as $key => $transaction)
            @php($borne = $whoBore->asReported(order: $transaction))
            <tr>
                <td class="k-cell--sl">{{ $expenseTransactionsTable->firstItem()+$key }}</td>
                <td class="k-cell--place"><a class="k-num" href="{{ route('admin.orders.details', ['id' => $transaction->id]) }}">#{{ $transaction->id }}</a></td>
                <td><span class="k-num k-quiet">{{ $transaction->orderTransaction?->transaction_id }}</span></td>
                <td><time class="k-quiet" datetime="{{ $transaction->updated_at?->toIso8601String() }}">{{ dateForItsReaders($transaction->updated_at, 'j F Y') }} <span class="k-num" dir="ltr">{{ $transaction->updated_at?->format(config('timeformat') ?: 'H:i') }}</span></time></td>
                <td>
                    <ul class="k-kinds">
                        @if ($transaction->coupon_discount_bearer == 'inhouse' || $borne['coupon']['platform'] > 0 || ($transaction->coupon_discount_bearer == 'seller' && $transaction->seller_is == 'admin'))
                            @if (isset($transaction->coupon->coupon_type))
                                @if ($transaction->coupon->coupon_type == 'free_delivery')
                                    <li>{{ translate('Free_Delivery_Promotion') }}</li>
                                @else
                                    <li>{{ ucwords(translateIfKnown(str_replace('_', ' ', ($transaction->coupon->coupon_type)))) }}</li>
                                @endif
                            @elseif(!is_null($transaction->coupon_code) && $transaction?->coupon_code != 0)
                                <li>{{ translate('Coupon_Discount') }}</li>
                            @endif
                        @endif
                        @if ($borne['set']['platform'] > 0)
                            <li>{{ translate('set_discount') }}</li>
                        @endif
                        @if ($transaction->free_delivery_bearer == 'admin')
                            <li>{{ ucwords(translateIfKnown(str_replace('_', ' ', $transaction->extra_discount_type))) }}</li>
                        @endif
                        @if($transaction?->refer_and_earn_discount > 0)
                            <li>{{ translate('Referral_Discount') }}</li>
                        @endif
                    </ul>
                </td>
                <td class="k-table__num k-cell--total">{{ orderMoney(order: $transaction, amount: ($transaction?->refer_and_earn_discount ?? 0) + $whoBore->borneBy(order: $transaction, party: 'platform') + ($transaction->free_delivery_bearer == 'admin' ? $transaction->extra_discount : 0)) }}</td>
                <td class="k-cell--do"><a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('admin.transaction.pdf-order-wise-expense-transaction', ['id'=>$transaction->id]) }}" aria-label="{{ translate('download_PDF') }}" data-k-tip="{{ translate('download_PDF') }}"><x-k.icon name="download" :size="15" /></a></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if(count($expenseTransactionsTable) == 0)
        <x-k.empty scene="candle_out" :title="translate('the_platform_bore_nothing_in_this_period')" :text="$search ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($expenseTransactionsTable->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">
                {{ translate('showing') }}
                <span class="k-num">{{ $expenseTransactionsTable->firstItem() }}–{{ $expenseTransactionsTable->lastItem() }}</span>
                {{ translate('of') }} <span class="k-num">{{ $expenseTransactionsTable->total() }}</span>
            </span>
            <div>{!! $expenseTransactionsTable->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
