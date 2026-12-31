{{-- Every vendor with what was sold, what the platform took of it and how much of it went back. --}}
@php
    use App\Services\Reports\MoneyOnThePage;

    $mostOf = $everyVendor->groupBy(static fn (object $row): string => MoneyOnThePage::keyOf($row))->map(static fn ($rows): float => (float) $rows->max('total_order_amount'));
@endphp
<x-k.data-view class="k-report-list" :title="translate('total_Vendor')" :count="number_format($orders->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_by_vendor_info')">
    <table class="k-table k-table--folds k-lines-table k-vendor-sales">
        <thead>
        <tr>
            <th>{{ translate('vendor-Info') }}</th>
            <th class="k-table__num">{{ translate('commission') }}</th>
            <th class="k-table__num">{{ translate('refund_Rate') }}</th>
            <th class="k-table__num">{{ translate('total_Order_Amount') }}</th>
            <th><span class="visually-hidden">{{ translate('action') }}</span></th>
        </tr>
        </thead>
        <tbody>
        @foreach($orders as $order)
            @php
                $long = round($order->total_order_amount / max(0.01, $mostOf[MoneyOnThePage::keyOf($order)] ?? 0.01) * 100, 1);
                $wentBack = $order->total_refund_amount !== null && $order->total_order_amount > 0 ? percentInFigures(figure: number_format(($order->total_refund_amount / $order->total_order_amount) * 100, 2)) : percentInFigures(figure: 0);
            @endphp
            <tr style="--k-share: {{ $long }}">
                <td class="k-cell--place">
                    @if (isset($order->seller->shop))
                        <a class="k-two-lines" href="{{ route('admin.vendors.view', ['id' => $order->seller->id]) }}" title="{{ $order->seller->shop->name }}">
                            <b dir="auto">{{ $order->seller->shop->name }}</b>
                            <small dir="auto">{{ $order->seller->f_name.' '.$order->seller->l_name }}</small>
                        </a>
                    @else
                        {{ translate('not_found') }}
                    @endif
                </td>
                <td class="k-table__num" @if (!(float) $order->total_admin_commission) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order->total_admin_commission) }}</td>
                <td class="k-table__num" @if (!(float) $order->total_refund_amount) data-k-nothing @endif><span class="k-num">{{ $wentBack }}</span></td>
                <td class="k-table__num k-cell--sum">{{ orderMoney(order: $order, amount: $order->total_order_amount) }}</td>
                <td class="k-cell--do">
                    @if($order->seller_id)
                        <a href="{{ route('admin.vendors.view', ['id'=>$order->seller_id]) }}" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" aria-label="{{ translate('view') }}" data-k-tip="{{ translate('view') }}"><x-k.icon name="eye" :size="15" /></a>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if(count($orders) <= 0)
        <x-k.empty scene="search_none" :title="translate('no_order_found')" :text="$search ? translate('no_vendor_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($orders->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">
                {{ translate('showing') }}
                <span class="k-num">{{ $orders->firstItem() }}–{{ $orders->lastItem() }}</span>
                {{ translate('of') }} <span class="k-num">{{ $orders->total() }}</span>
            </span>
            <div>{!! $orders->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
