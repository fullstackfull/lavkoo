{{-- The orders of these days, each with the tax in it; what the tax is made of stands on the slip that opens. --}}
<x-k.data-view class="k-report-list" :title="translate('All_VAT')" :count="number_format($orderTransactions->total())" searchName="search" :searchValue="request('search')" :searchPlaceholder="translate('search_by_order_or_tax')">
    @if ($orderTransactions->total() > 0)
        <x-slot:actions>
            @foreach (['excel' => translate('Excel'), 'csv' => translate('CSV')] as $kind => $words)
                <a class="k-btn k-btn--secondary" href="{{ route('vendor.report.get-vat-report-export', ['export_type' => $kind, 'shop_id' => $shop->id, ...request()->only(['dates', 'search'])]) }}"><x-k.icon name="download" :size="15" /> {{ $words }}</a>
            @endforeach
        </x-slot:actions>
        <table class="k-table k-table--folds k-lines-table k-tax-lines">
            <thead>
            <tr>
                <th>{{ translate('Order_ID') }}</th>
                <th>{{ translate('VAT_Type') }}</th>
                <th class="k-table__num">{{ translate('Order_Amount') }}</th>
                <th class="k-table__num">{{ translate('VAT_Amount') }}</th>
                <th><span class="visually-hidden">{{ translate('Action') }}</span></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($orderTransactions as $orderTransaction)
                @php
                    $record = $reportMoney->recordOf(transaction: $orderTransaction);
                    $taxes = $orderTransaction->orderTaxes;
                    $kinds = $taxes->sortBy('tax_on')->groupBy(fn (object $one): string => $one['tax_on'] . '|' . $one['tax_name']);
                    $tax = count($taxes) > 0 ? $taxes->sum('tax_amount') : $orderTransaction->order?->total_tax_amount;
                @endphp
                <tr style="--k-share: {{ $orderTransaction['order_amount'] > 0 ? round(min(1, max(0, $tax / $orderTransaction['order_amount'])) * 100, 1) : 0 }}">
                    <td class="k-cell--place"><a class="k-num" target="_blank" href="{{ route('vendor.orders.details', ['id' => $orderTransaction['order_id']]) }}">{{ '#' . $orderTransaction['order_id'] }}</a><small class="k-line-by">{{ $orderTransaction->order?->created_at ? dateForItsReaders($orderTransaction->order->created_at, 'j F Y') : '' }}</small></td>
                    <td>{{ $orderTransaction->order?->tax_model == 'include' ? translate('Tax_Included') : translate($taxes->first()?->tax_type ?? 'Order_Wise') }}</td>
                    <td class="k-table__num">{{ orderMoney(order: $record, amount: $orderTransaction['order_amount']) }}</td>
                    <td class="k-table__num k-cell--total k-tax-lines__tax">{{ orderMoney(order: $record, amount: $tax) }}
                        @if (count($kinds) > 1)
                            @foreach ($kinds as $kind => $same)<small>{{ ucwords($same->first()['tax_name']) }}: {{ $taxLines[$orderTransaction['id']][$kind] }}</small>@endforeach
                        @endif
                    </td>
                    <td class="k-cell--do"><button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" data-toggle="offcanvas" data-target="#vatDetailsOffcanvas-{{ $orderTransaction['id'] }}" aria-label="{{ translate('Details') }}" data-k-tip="{{ translate('Details') }}"><x-k.icon name="receipt" :size="16" /></button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <x-k.empty :scene="request('search') ? 'search_none' : 'receipt'" :title="translate('no_order_found')" :text="request('search') ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($orderTransactions->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $orderTransactions->firstItem() }}–{{ $orderTransactions->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $orderTransactions->total() }}</span></span>
            <div>{!! $orderTransactions->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
