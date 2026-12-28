@extends('layouts.vendor.app')
@section('title', translate('order_List'))

@section('content')
    @php
        use App\Utils\OrderManager;
        use Illuminate\Support\Arr;
        use Illuminate\Support\Carbon;

        $statusHeading = match ($status) {
            'all' => translate('orders_list_all'),
            'pending' => translate('orders_list_pending'),
            'confirmed' => translate('orders_list_confirmed'),
            'processing' => translate('orders_list_processing'),
            'out_for_delivery' => translate('orders_list_out_for_delivery'),
            'delivered' => translate('orders_list_delivered'),
            'returned' => translate('orders_list_returned'),
            'failed' => translate('orders_list_failed'),
            'canceled' => translate('orders_list_canceled'),
            default => translate('order_List'),
        };

        // Everything the places of the road, the export link and the pages carry, so that each of them shows the rows this list is narrowed to.
        $currentFilters = array_filter([
            'delivery_man_id' => request('delivery_man_id'),
            'from' => $from, 'to' => $to,
            'filter' => $filter,
            'searchValue' => $searchValue,
            'seller_id' => $vendorId,
            'customer_id' => $customerId,
            'date_type' => $dateType,
            'payment_status' => $paymentPaidStatus,
            'order_current_status' => $orderStatus,
            'order_amount_settlement' => request('order_amount_settlement'),
            'order_types' => $orderTypes,
        ], static fn ($value) => !in_array($value, [null, '', [], 'all'], true));
        $list = static fn (array $filters, ?string $part = null): string => route('vendor.orders.list', ['status' => $part ?? $status] + $filters + $sorting->inTheAddress());
        $without = static fn (string ...$names): array => array_diff_key($currentFilters, array_flip($names));

        $stage = static fn (string $key, string $label, string $counted): array => ['key' => $key, 'label' => translate($label), 'count' => $allOrdersInfo[$counted], 'href' => $list($without('order_current_status'), $key)];
        $stages = [
            $stage('pending', 'Pending', 'pending_order'),
            $stage('confirmed', 'Confirmed', 'confirmed_order'),
            $stage('processing', 'Packaging', 'processing_order'),
            $stage('out_for_delivery', 'Out_for_Delivery', 'out_for_delivery_order'),
            $stage('delivered', 'Delivered', 'delivered_order'),
        ];
        $exits = [
            $stage('canceled', 'Canceled', 'canceled_order') + ['after' => 0],
            $stage('failed', 'Failed_to_Deliver', 'failed_order') + ['after' => 3],
            $stage('returned', 'Returned', 'returned_order') + ['after' => 4],
        ];

        $quick = array_filter([
            [translate('Today'), ['date_type' => 'today']],
            [translate('this_Week'), ['date_type' => 'this_week']],
            [translate('Unpaid'), ['payment_status' => ['unpaid']]],
            in_array($status, ['all', 'delivered'], true) && !request()->has('delivery_man_id') ? [translate('POS'), ['order_types' => ['pos']]] : null,
        ]);
        $isAsked = static fn (array $wanted): bool => array_intersect_key($currentFilters, $wanted) == $wanted;
        $openlyAsked = array_merge(...array_column(array_filter($quick, static fn (array $one): bool => $isAsked($one[1])), 1));

        // What the list is narrowed to, in the words of the drawer that asked it.
        $say = static fn (mixed $values, array $names): string => implode(' / ', array_map(static fn ($value) => $names[$value] ?? $value, Arr::wrap($values)));
        $applied = array_filter([
            'searchValue' => [translate('search'), $searchValue],
            'date_type' => match ($dateType) {
                'today' => [translate('Date_Type'), translate('Today')],
                'this_week' => [translate('Date_Type'), translate('this_Week')],
                'this_month' => [translate('Date_Type'), translate('this_Month')],
                'this_year' => [translate('Date_Type'), translate('this_Year')],
                'custom_date' => [translate('Date_Type'), dateForItsReaders($from, 'j M Y') . ' – ' . dateForItsReaders($to, 'j M Y')],
                default => null,
            },
            'payment_status' => [translate('Payment_Status'), $say($paymentPaidStatus, ['paid' => translate('Paid'), 'unpaid' => translate('Unpaid')])],
            'order_types' => [translate('order_type'), $say($orderTypes, ['pos' => translate('Only_POS_Orders'), 'default_type' => translate('Only_Website_Orders')])],
            'order_current_status' => [translate('Order_Status'), $say($orderStatus, array_column([...$stages, ...$exits], 'label', 'key'))],
            'order_amount_settlement' => [translate('after_a_change_of_the_products'), $say(request('order_amount_settlement', []), ['return' => translate('the_customer_gets_money_back'), 'due' => translate('the_customer_still_owes')])],
            'customer_id' => [translate('Customer'), is_object($customer) ? $customer['f_name'] . ' ' . $customer['l_name'] : $customerId],
            'delivery_man_id' => [translate('delivery_man'), request('delivery_man_id')],
        ]);
        $applied = array_diff_key(array_intersect_key($applied, $currentFilters), $openlyAsked);
        $columns = ['number' => translate('order_Date')] + ($sorting->offers('amount') ? ['amount' => translate('amount')] : []);
    @endphp

    <x-k.area name="shop-day" script />
    <div class="content container-fluid k-shop-orders" data-k-orders
         data-k-moves='@json(['address' => route('vendor.orders.status'), 'failed' => translate('could_not_update_the_orders'), 'close' => translate('Close')])'>
        <x-k.page-header :title="$statusHeading">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('vendor.orders.export-excel', ['status' => $status] + $currentFilters + $sorting->inTheAddress()) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('export') }}
                </a>
            </x-slot:actions>
        </x-k.page-header>

        @if ($leaving && !$currentFilters && $orders->currentPage() === 1 && !$sorting->isAsked())
            @include('vendor-views.order.partials._leaving')
        @endif

        <x-k.journey :at="$status" :all="['label' => translate('all'), 'count' => array_sum($allOrdersInfo), 'href' => $list($currentFilters, 'all')]"
                     :steps="$stages" :exits="$exits" aria-label="{{ translate('where_the_orders_are') }}" />

        <x-k.data-view :order="$sorting" :names="$columns" searchName="searchValue" :searchValue="$searchValue"
                       :searchPlaceholder="translate('search_by_order_number_name_or_phone')">

            <x-slot:quick>
                @foreach ($quick as [$label, $wanted])
                    @php $isOn = $isAsked($wanted); @endphp
                    <a class="k-quick" @if ($isOn) aria-current="true" @endif
                       href="{{ $list($isOn ? $without(...array_keys($wanted)) : $wanted + $without(...array_keys($wanted), ...(isset($wanted['date_type']) ? ['from', 'to'] : []))) }}">{{ $label }}</a>
                @endforeach
            </x-slot:quick>

            <x-slot:actions>
                <button type="button" class="k-btn k-btn--secondary" data-toggle="offcanvas" data-target="#offcanvasOrderFilter">
                    <x-k.icon name="filter" :size="15" /> {{ translate('Filter') }}
                    @if ($applied)<span class="k-count k-num">{{ count($applied) }}</span>@endif
                </button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as $name => [$label, $asked])
                        <x-k.chip :key="$label" :without="$list($without($name, ...($name === 'date_type' ? ['from', 'to'] : [])))">{{ $asked }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('vendor.orders.list', ['status' => $status]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            <table class="k-table k-table--folds k-table--card">
                <thead>
                <tr>
                    <x-k.sort :order="$sorting" by="number">{{ translate('order') }}</x-k.sort>
                    <th class="k-cell--goods">{{ translate('products') }}</th>
                    <th class="k-cell--grows">{{ translate('customer') }}</th>
                    <th class="k-cell--pay">{{ translate('payment') }}</th>
                    <x-k.sort :order="$sorting" by="amount" class="k-table__num">{{ translate('amount') }}</x-k.sort>
                    @if($status == 'all')
                        <th class="k-cell--state">{{ translate('status') }}</th>
                    @endif
                    <th class="k-cell--do"></th>
                </tr>
                </thead>
                <tbody>
                @foreach($orders as $order)
                    @php
                        $orderTotalPriceSummary = OrderManager::getOrderTotalPriceSummary(order: $order);
                        $placedOn = Carbon::parse($order['created_at']);
                        $next = $nextStep->of(order: $order);
                    @endphp
                    <tr data-k-row="{{ $order['id'] }}" data-k-side="{{ route('vendor.orders.quick-view', ['id' => $order['id']]) }}" data-k-side-page="{{ route('vendor.orders.details', [$order['id']]) }}"
                        data-k-side-title="{{ translate('order') }} {{ $order['id'] }}" data-k-side-name="{{ $order['id'] }}" data-k-status="{{ $order['order_status'] }}">
                        <td class="k-cell--key">
                            <span class="k-row k-row--tight">
                                <a class="k-table__key k-num" href="{{ route('vendor.orders.details', [$order['id']]) }}">{{ $order['id'] }}</a>
                                @if($order->order_type == 'POS')
                                    <x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>
                                @endif
                                @if($order->edited_status == 1)
                                    <x-k.badge tone="info" :dot="false">{{ translate('Edited') }}</x-k.badge>
                                @endif
                                @if( $order->edited_status == 1 && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order?->latestEditHistory?->order_due_payment_method != "offline_payment" && $order?->latestEditHistory?->order_due_payment_method != "cash_on_delivery" && $order?->latestEditHistory?->order_due_amount > 0)
                                    <span class="k-owes" title="{{ translate('customer_will_pay_due_the_amount') }}"><x-k.icon name="alert" :size="14" /></span>
                                @elseif($order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == 'pending' && $order?->latestEditHistory?->order_return_amount > 0)
                                    <span class="k-owes" title="{{ translate('you_need_to_return_the_excess_amount_to_the_customer.') }}"><x-k.icon name="refresh" :size="14" /></span>
                                @endif
                            </span>
                            <time class="k-table__under" datetime="{{ $placedOn->toIso8601String() }}" title="{{ dateForItsReaders($placedOn, 'l j F Y g:i A') }}">{{ dateForItsReaders($placedOn, $placedOn->isToday() ? 'g:i A' : ($placedOn->isCurrentYear() ? 'j M g:i A' : 'j M Y')) }}</time>
                        </td>
                        <td class="k-cell--goods">
                            <span class="k-goods">
                                @foreach ($order->details->take(3) as $line)
                                    <img src="{{ getStorageImages(path: $line->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="42" height="42" loading="lazy" data-k-flies>
                                @endforeach
                                <span class="k-goods__many k-num" title="{{ translate('quantity') }}">× {{ $order->details->sum('qty') }}</span>
                            </span>
                        </td>
                        <td class="k-cell--grows">
                            @if($order->is_guest)
                                <strong>{{translate('guest_customer')}}</strong>
                            @elseif($order->customer_id == 0)
                                <strong>{{ translate('Walk-In-Customer') }}</strong>
                            @else
                                @if($order->customer)
                                    <strong dir="auto">{{ $order->customer['f_name'].' '.$order->customer['l_name'] }}</strong>
                                    @if($order->customer['phone'])
                                        <a class="k-table__under" dir="ltr" href="tel:{{ $order->customer['phone'] }}">{{ $order->customer['phone'] }}</a>
                                    @else
                                        <a class="k-table__under" href="mailto:{{ $order->customer['email'] }}">{{ $order->customer['email'] }}</a>
                                    @endif
                                @else
                                    <x-k.badge tone="danger">{{translate('invalid_customer_data')}}</x-k.badge>
                                @endif
                            @endif
                        </td>
                        <td class="k-cell--pay">
                            @if($order->payment_status=='paid')
                                <span class="k-pay is-paid"><i aria-hidden="true"></i><span class="k-pay__words"><span>{{translate('paid')}}</span>
                            @else
                                <span class="k-pay"><i aria-hidden="true"></i><span class="k-pay__words"><span>{{translate('unpaid')}}</span>
                            @endif
                                @if($status != 'all')
                                    <small>{{translateIfKnown(str_replace('_',' ',$order['payment_method']))}}</small>
                                @endif
                                </span></span>
                        </td>
                        <td class="k-table__num"><span class="k-num">{{ orderMoney(order: $order, amount: $orderTotalPriceSummary['totalAmount']) }}</span></td>
                        @if($status == 'all')
                            <td class="k-cell--state" data-k-state>@include('vendor-views.order.partials._state', ['status' => $order['order_status']])</td>
                        @endif
                        <td class="k-cell--do">
                            <div class="k-table__actions">
                                @if ($next)
                                    <button type="button" class="k-btn k-btn--sm k-next" value="{{ $order['id'] }}" data-k-move="{{ $next['status'] }}" data-k-sure="{{ translate('press_again_to_confirm') }}"><span>{{ $next['words'] }}</span></button>
                                @endif
                                @if ($order->edited_status == 1 && $order?->edit_return_amount > 0)
                                    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('Return_Amount') }}" data-toggle="modal" data-target="#returnDueAmountModal-{{ $order['id'] }}">
                                        <x-k.icon name="refresh" :size="16" />
                                    </button>
                                @endif
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" target="_blank" title="{{translate('invoice')}}" href="{{route('vendor.orders.generate-invoice',[$order['id']])}}">
                                    <x-k.icon name="download" :size="16" />
                                </a>
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{translate('view')}}" data-k-side-open aria-controls="k-side" aria-expanded="false" href="{{route('vendor.orders.details',[$order['id']])}}">
                                    <x-k.icon name="eye" :size="16" />
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if(count($orders)==0)
                <x-k.empty scene="{{ $currentFilters ? 'search_none' : 'bag_empty' }}" :title="translate('no_order_found')"
                           :text="$searchValue ? translate('no_order_matches_your_search') : ($currentFilters ? translate('no_order_matches_the_filters_you_applied') : translate('orders_will_appear_here_as_soon_as_a_customer_checks_out'))">
                    @if ($currentFilters)
                        <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('vendor.orders.list', ['status' => $status]) }}">{{ translate('clear_all') }}</a></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($orders->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $orders->firstItem() }}–{{ $orders->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $orders->total() }}</span>
                    </span>
                    <div>{!! $orders->appends($currentFilters + $sorting->inTheAddress())->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    <span id="message-date-range-text" data-text="{{ translate("invalid_date_range") }}"></span>
    <span id="js-data-example-ajax-url" data-url="{{ route('vendor.orders.customers') }}"></span>

    @include('vendor-views.order.partials._filter-offcanvas')

    @foreach($orders as $order)
        @if ($order->edited_status == 1 && $order?->edit_return_amount > 0)
            @include('vendor-views.order.partials.modal.order-edit-return-amount-modal', ['order' => $order])
        @endif
    @endforeach
@endsection

@push('script')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/order.js')}}"></script>
@endpush
