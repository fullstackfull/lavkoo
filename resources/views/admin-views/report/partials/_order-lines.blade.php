{{-- The orders of the report, each in the money it was sold in. --}}
<x-k.data-view class="k-report-list" :title="translate('total_Orders')" :count="$orders->total()" searchName="search" :searchValue="$search" :searchPlaceholder="translate('search_by_order_id')">
    <x-slot:actions>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.report.order-report-excel', ['date_type'=>request('date_type'), 'seller_id'=>request('seller_id'), 'from'=>request('from'), 'to'=>request('to'), 'search'=>request('search')]) }}">
            <x-k.icon name="download" :size="15" /> {{ translate('Excel') }}
        </a>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.report.order-report-pdf', ['date_type'=>request('date_type'), 'seller_id'=>request('seller_id'), 'from'=>request('from'), 'to'=>request('to'), 'search'=>request('search')]) }}">
            <x-k.icon name="download" :size="15" /> PDF
        </a>
    </x-slot:actions>

    <table class="k-table k-table--folds k-lines-table k-order-lines">
        <thead>
        <tr>
            <th>{{ translate('order_ID') }}</th>
            <th class="k-table__num">{{ translate('Due_Amount') }}</th>
            <th class="k-table__num">{{ translate('Return_Amount') }}</th>
            <th class="k-table__num">{{ translate('product_Discount') }}</th>
            <th class="k-table__num">{{ translate('coupon_Discount') }}</th>
            <th class="k-table__num">{{ translate('referral_Discount') }}</th>
            <th class="k-table__num">{{ translate('shipping_Charge') }}</th>
            <th class="k-table__num">{{ translate('VAT/TAX') }}</th>
            <th class="k-table__num">{{ translate('commission') }}</th>
            <th class="k-table__num">{{ translate('deliveryman_incentive') }}</th>
            <th class="k-table__num">{{ translate('total_Amount') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($orders as $order)
            @php($inAll = $order?->order_amount + $order?->edit_due_amount - $order?->edit_return_amount)
            @php($shipping = $order->shipping_cost - ($order->extra_discount_type == 'free_shipping_over_order_amount' ? $order->extra_discount : 0))
            <tr @if (mb_strlen(orderMoney(order: $order, amount: $inAll)) > 12) data-k-long @endif>
                <td class="k-cell--place">
                    <a class="k-num" href="{{route('admin.orders.details',['id'=>$order->id])}}">#{{$order->id}}</a>
                    <x-k.state :status="$order['order_status']" class="k-state--small">{{ translate(match ($order['order_status']) { 'processing' => 'packaging', 'failed' => 'failed_to_deliver', default => $order['order_status'] }) }}</x-k.state>
                </td>
                <td class="k-table__num" @if (!(float) $order?->edit_due_amount) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order?->edit_due_amount??0) }}</td>
                <td class="k-table__num" @if (!(float) $order?->edit_return_amount) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order?->edit_return_amount??0) }}</td>
                <td class="k-table__num" @if (!(float) $order?->details_sum_discount) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order?->details_sum_discount??0) }}</td>
                <td class="k-table__num" @if (!(float) $order?->discount_amount) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order?->discount_amount??0) }}</td>
                <td class="k-table__num" @if (!(float) $order?->refer_and_earn_discount) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order?->refer_and_earn_discount ?? 0) }}</td>
                <td class="k-table__num" @if (!(float) $shipping) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $shipping) }}</td>
                <td class="k-table__num" @if (!(float) ($order?->total_tax_amount ?? $order?->details_sum_tax)) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order?->total_tax_amount ?? $order?->details_sum_tax) }}</td>
                <td class="k-table__num" @if (!(float) $order?->admin_commission) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order?->admin_commission??0) }}</td>
                <td class="k-table__num" @if (!(float) $order?->deliveryman_charge) data-k-nothing @endif>{{ orderMoney(order: $order, amount: $order?->deliveryman_charge??0) }}</td>
                <td class="k-table__num k-cell--total">{{ orderMoney(order: $order, amount: $inAll) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if(count($orders)==0)
        <x-k.empty scene="search_none" :title="translate('no_order_found')" :text="$search ? translate('no_order_matches_your_search') : translate('choose_a_longer_period_to_see_more')" />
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
