{{-- Every vendor, one line for each currency it sold in, the one who earned most first. --}}
@php
    $columns = ['earn_from_order' => 'earn_From_Order', 'earn_from_shipping' => 'earn_From_Shipping', 'deliveryman_incentive' => 'deliveryman_incentive', 'commission_given' => 'commission_Given', 'discount_given' => 'discount_Given', 'tax_collected' => 'tax_Collected', 'refund_given' => 'refund_Given'];
    $lines = collect($seller_earn_table)->filter(static fn (array $row): bool => (bool) $row['vendor_id'])->sortByDesc('total_earning');
    $mostOf = $lines->groupBy(static fn (array $row): string => $money::keyOf($row))->map(static fn ($rows): float => (float) $rows->max(static fn (array $row): float => abs((float) $row['total_earning'])));
    $place = [];
@endphp
<section class="k-lines-of" data-k-lines data-k-first="15">
    <header class="k-pane__head"><h2 class="k-title">{{ translate('earnings_line_by_line') }}</h2></header>
    @if ($lines->isNotEmpty())
        <div class="k-table-wrap">
            <table id="datatable" class="k-table k-table--folds k-lines-table">
                <thead>
                <tr>
                    <th class="k-cell--sl">{{ translate('SL') }}</th>
                    <th>{{ translate('vendor_Info') }}</th>
                    @foreach ($columns as $words)<th class="k-table__num">{{ translate($words) }}</th>@endforeach
                    <th class="k-table__num">{{ translate('total_Earning') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($lines as $seller_earn)
                    @php
                        $countedIn = $money::keyOf($seller_earn);
                        $marks = $money->marks($seller_earn);
                        $line = $place[$countedIn] = ($place[$countedIn] ?? 0) + 1;
                        $share = $mostOf[$countedIn] > 0 ? round(abs((float) $seller_earn['total_earning']) / $mostOf[$countedIn] * 100, 1) : 0;
                        $written = orderMoney(order: $seller_earn, amount: $seller_earn['total_earning']);
                    @endphp
                    <tr {{ $marks }} @if (mb_strlen($written) > 13) data-k-long @endif style="--k-share: {{ $share }}">
                        <td class="k-cell--sl">{{ $line }}</td>
                        <td class="k-cell--place"><a class="k-line-name" title="{{ $seller_earn['vendor_info'] }}" dir="auto" href="{{ route('admin.vendors.view', ['id' => $seller_earn['vendor_id']]) }}">{{ $seller_earn['vendor_info'] }}</a></td>
                        @foreach ($columns as $name => $words)
                            <td class="k-table__num" @if (!(float) $seller_earn[$name]) data-k-nothing @endif>{{ orderMoney(order: $seller_earn, amount: $seller_earn[$name]) }}</td>
                        @endforeach
                        <td class="k-table__num k-cell--sum">{{ orderMoney(order: $seller_earn, amount: $seller_earn['total_earning']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <button type="button" class="k-btn k-btn--secondary k-lines-of__rest" data-k-rest hidden>{{ translate('show_all') }} <b class="k-num" data-k-rest-count></b></button>
    @else
        <x-k.empty scene="receipt" :title="translate('nothing_was_earned_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
    @endif
</section>
