{{-- Every order of the period in the money it was sold in; the rest of its figures open beneath its line. --}}
@php
    $asked = ['date_type' => request('date_type'), 'from' => request('from'), 'to' => request('to'), 'search' => request('search')];
@endphp
<x-k.data-view class="k-report-list" :title="translate('total_Orders')" :count="number_format($orders->total())" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_by_order_id')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.report.order-report-pdf', $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('Download_PDF') }}</a>
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.report.order-report-excel', $asked) }}"><x-k.icon name="download" :size="15" /> {{ translate('Excel') }}</a>
    </x-slot:actions>

    @if (count($orders))
        <table class="k-table k-table--folds k-lines-table k-settled k-book-lines">
            <thead>
            <tr>
                <th>{{ translate('order_ID') }}</th>
                <th>{{ translate('status') }}</th>
                <th class="k-table__num">{{ translate('VAT/TAX') }}</th>
                <th class="k-table__num">{{ translate('commission') }}</th>
                <th class="k-table__num">{{ translate('total_Amount') }}</th>
                <th><span class="visually-hidden">{{ translate('action') }}</span></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($orders as $order)
                @php
                    $mark = match ($order['order_status']) { 'delivered' => 'k-mark--delivered', 'canceled', 'failed', 'returned' => 'k-mark--gone', default => 'k-mark--waiting' };
                    $stands = ['processing' => 'packaging', 'failed' => 'failed_to_deliver'][$order['order_status']] ?? $order['order_status'];
                    $figures = [
                        [translate('product_Discount'), $order->details_sum_discount], [translate('coupon_Discount'), $order->discount_amount], [translate('referral_Discount'), $order?->refer_and_earn_discount ?? 0],
                        [translate('shipping_Charge'), $order->shipping_cost - ($order->extra_discount_type == 'free_shipping_over_order_amount' ? $order->extra_discount : 0)], [translate('deliveryman_incentive'), $order->deliveryman_charge],
                    ];
                    $tax = $order->total_tax_amount ?? $order->details_sum_tax;
                @endphp
                <tr data-k-line>
                    <td class="k-cell--place"><a class="k-num" href="{{ route('vendor.orders.details', [$order->id]) }}">#{{ $order->id }}</a><small class="k-line-by">{{ dateForItsReaders($order->created_at, 'j F Y') }}</small></td>
                    <td><span class="k-line-paid"><small><i class="k-mark {{ $mark }}" aria-hidden="true"></i>{{ translate($stands) }}</small></span></td>
                    <td class="k-table__num" @if (!(float) $tax) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $tax) }}</td>
                    <td class="k-table__num" @if (!(float) $order->admin_commission) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order->admin_commission) }}</td>
                    <td class="k-table__num k-cell--total">{{ orderMoney(order: $order, amount: $order->order_amount) }}</td>
                    <td class="k-cell--do"><span class="k-line-do"><button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon k-line-open" data-k-line-open aria-expanded="false" aria-controls="told-{{ $order->id }}" aria-label="{{ translate('all_figures_of_this_order') }}" data-k-tip="{{ translate('all_figures_of_this_order') }}"><x-k.icon name="chevron-down" :size="15" /></button></span></td>
                </tr>
                <tr class="k-line-more" id="told-{{ $order->id }}" hidden>
                    <td colspan="6"><dl>@foreach ($figures as [$words, $figure])<div @if (!(float) $figure) data-k-nothing @endif><dt>{{ $words }}</dt><dd>{{ orderMoney(order: $order, amount: $figure) }}</dd></div>@endforeach</dl></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @else
        <x-k.empty :scene="$search ? 'search_none' : 'receipt'" :title="translate('no_order_found')" :text="$search ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
    @endif

    @if ($orders->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $orders->firstItem() }}–{{ $orders->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $orders->total() }}</span></span>
            <div>{!! $orders->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
