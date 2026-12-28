{{-- Every gift: to whom, with which payment it came, what was paid in and what the platform laid on top. --}}
@use('App\Utils\Helpers')
@if ($bonuses->total() > 0 || $filters['search'])
<x-k.data-view class="k-report-list" :order="$sorting" :names="['date' => translate('transaction_date'), 'paid_in' => translate('add_fund'), 'bonus' => translate('bonus_amount')]" :title="translate('total_transactions')" :count="number_format($bonuses->total())" searchName="search" :searchValue="$filters['search']" :searchPlaceholder="translate('search_by_Name_or_Email_or_Phone')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.transaction.wallet-bonus-pdf', request()->except('page')) }}"><x-k.icon name="download" :size="15" /> <span class="text">{{ translate('download_PDF') }}</span></a>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.transaction.wallet-bonus-export-excel', request()->except('page')) }}"><x-k.icon name="download" :size="15" /> {{ translate('export') }}</a>
    </x-slot:actions>

    <table class="k-table k-table--folds k-lines-table k-gift-lines">
        <thead>
        <tr>
            <th class="k-cell--sl">{{ translate('SL') }}</th>
            <th>{{ translate('Customer_Name') }}</th>
            <th>{{ translate('transaction_ID') }}</th>
            <x-k.sort :order="$sorting" by="date">{{ translate('transaction_date') }}</x-k.sort>
            <th>{{ translate('payment_method') }}</th>
            <x-k.sort :order="$sorting" by="paid_in" class="k-table__num">{{ translate('add_fund') }}</x-k.sort>
            <x-k.sort :order="$sorting" by="bonus" class="k-table__num">{{ translate('bonus_amount') }}</x-k.sort>
            <th><span class="visually-hidden">{{ translate('action') }}</span></th>
        </tr>
        </thead>
        <tbody>
        @foreach ($bonuses as $place => $bonus)
            <tr>
                <td class="k-cell--sl">{{ $bonuses->firstItem() + $place }}</td>
                <td class="k-cell--place" dir="auto">{{ $bonus->user ? $bonus->user->f_name . ' ' . $bonus->user->l_name : translate('not_found') }}</td>
                <td><span class="k-num k-quiet k-break">{{ $bonus->transaction_id }}</span></td>
                <td><time class="k-quiet" datetime="{{ $bonus->created_at?->toIso8601String() }}">{{ dateForItsReaders($bonus->created_at, 'j F Y') }} <span class="k-num" dir="ltr">{{ $bonus->created_at?->format(config('timeformat') ?: 'H:i') }}</span></time></td>
                <td>{{ $bonus->payment_method ? \App\Services\Payments\NameOfAGateway::shown(key: $bonus->payment_method) : '—' }}</td>
                <td class="k-table__num">{{ walletMoney(movement: $bonus, amount: $bonus->credit) }}</td>
                <td class="k-table__num k-cell--total">{{ walletBalanceMoney(movement: $bonus, amount: $bonus->admin_bonus) }}</td>
                <td class="k-cell--do">
                    @if (Helpers::module_permission_check('people'))
                        <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" data-k-tip="{{ translate('transactions') }}" aria-label="{{ translate('transactions') }}" href="{{ route('admin.customer.wallet.report', ['customer_id' => $bonus->user_id]) }}"><x-k.icon name="eye" :size="15" /></a>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if ($bonuses->isEmpty())
        <x-k.empty scene="search_none" :title="translate('no_wallet_bonus_was_given_in_this_period')" />
    @endif

    @if ($bonuses->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">
                {{ translate('showing') }}
                <span class="k-num">{{ $bonuses->firstItem() }}–{{ $bonuses->lastItem() }}</span>
                {{ translate('of') }} <span class="k-num">{{ $bonuses->total() }}</span>
            </span>
            <div>{!! $bonuses->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
@endif
