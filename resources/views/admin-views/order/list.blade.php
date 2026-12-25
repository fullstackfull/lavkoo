@extends('layouts.admin.app')

@section('title', translate('order_List'))

@section('content')
    @php
        use App\Utils\OrderManager;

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

        // Everything the export link and the pagination have to carry so a filtered
        // view exports and paginates the same rows it is showing.
        $currentFilters = [
            'delivery_man_id'          => request('delivery_man_id'),
            'from'                     => $from,
            'to'                       => $to,
            'filter'                   => $filter,
            'searchValue'              => $searchValue,
            'seller_id'                => $vendorId,
            'customer_id'              => $customerId,
            'date_type'                => $dateType,
            'payment_status'           => request('payment_status'),
            'order_current_status'     => request('order_current_status'),
            'order_amount_settlement'  => request('order_amount_settlement'),
        ];
        $hasFilters = collect($currentFilters)->filter(fn ($value) => !is_null($value) && $value !== '' && $value !== [])->isNotEmpty();

        $stage = fn (string $key, string $label, string $counted): array => ['label' => $label, 'count' => $allOrdersInfo[$counted], 'href' => route('admin.orders.list', [$key])];
        $stages = [
            $stage('pending', translate('Pending'), 'pending_order'),
            $stage('confirmed', translate('Confirmed'), 'confirmed_order'),
            $stage('processing', translate('Packaging'), 'processing_order'),
            $stage('out_for_delivery', translate('Out_For_Delivery'), 'out_for_delivery_order'),
            $stage('delivered', translate('Delivered'), 'delivered_order'),
        ];
        $exits = [
            $stage('canceled', translate('Canceled'), 'canceled_order'),
            $stage('returned', translate('Returned'), 'returned_order'),
            $stage('failed', translate('Failed_to_Deliver'), 'failed_order'),
        ];

        // A bulk action may only set statuses that need no per-order input; the
        // endpoint enforces the same list.
        $bulkStatuses = [
            'confirmed'        => translate('Confirmed'),
            'processing'       => translate('Packaging'),
            'out_for_delivery' => translate('Out_For_Delivery'),
            'delivered'        => translate('Delivered'),
            'canceled'         => translate('Canceled'),
        ];

        $statusTone = fn ($value) => match ($value) {
            'delivered', 'confirmed' => 'success',
            'processing', 'out_for_delivery' => 'warning',
            'pending' => 'info',
            default => 'danger',
        };
    @endphp

    <div class="content container-fluid">
        <x-k.page-header :title="$statusHeading">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download"
                            :href="route('admin.orders.export-excel', ['status' => $status] + $currentFilters)">
                    {{ translate('export') }}
                </x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @if ($status == 'all')
            <x-k.journey class="mb-3" :steps="$stages" :exits="$exits" aria-label="{{ translate('where_the_orders_are') }}" />
        @endif

        <x-k.data-view :title="translate('order_List')" :count="$orders->total()" :selectable="true"
                       searchName="searchValue" :searchValue="$searchValue"
                       :searchPlaceholder="translate('search_by_Order_ID')">

            <x-slot:actions>
                <div class="position-relative">
                    @if ($hasFilters)
                        {{-- A filtered list that looks unfiltered is how people misread a report. --}}
                        <span class="position-absolute inset-inline-end-0 top-0 mt-n1 me-n1 btn-circle bg-danger border border-white border-2"
                              style="--size: 10px;"></span>
                    @endif
                    <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas"
                                data-bs-target="#offcanvasOrderFilter">
                        {{ translate('Filter') }}
                    </x-k.button>
                </div>
            </x-slot:actions>

            @if ($hasFilters)
                <x-slot:filters>
                    @foreach ($currentFilters as $key => $value)
                        @continue(is_null($value) || $value === '' || $value === [])
                        <x-k.chip :key="translate(str_replace('_', ' ', $key))" :removable="false">
                            {{ is_array($value) ? implode(', ', $value) : $value }}
                        </x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.orders.list', [$status]) }}">
                        {{ translate('clear_all') }}
                    </a>
                </x-slot:filters>
            @endif

            <x-slot:bulk>
                @foreach ($bulkStatuses as $value => $label)
                    <x-k.button variant="secondary" size="sm" data-k-bulk-status="{{ $value }}">
                        {{ translate('mark_as') }} {{ $label }}
                    </x-k.button>
                @endforeach
            </x-slot:bulk>

            <table class="k-table" id="order-table">
                <thead>
                <tr>
                    <th style="inline-size:44px">
                        <input type="checkbox" data-k-select-all aria-label="{{ translate('select_all') }}">
                    </th>
                    <th>{{ translate('order_ID') }}</th>
                    <th>{{ translate('order_date') }}</th>
                    <th>{{ translate('customer_info') }}</th>
                    <th>{{ translate('Store') }}</th>
                    <th class="k-table__num">{{ translate('total_amount') }}</th>
                    <th>{{ $status == 'all' ? translate('order_status') : translate('payment_method') }}</th>
                    <th></th>
                </tr>
                </thead>

                <tbody>
                @foreach ($orders as $key => $order)
                    @php $orderTotalPriceSummary = OrderManager::getOrderTotalPriceSummary(order: $order); @endphp
                    <tr class="status-{{ $order['order_status'] }} class-all">
                        <td>
                            <input type="checkbox" data-k-row-select value="{{ $order['id'] }}"
                                   aria-label="{{ translate('select_order') }} {{ $order['id'] }}">
                        </td>

                        <td>
                            <div class="k-row k-row--tight">
                                <a class="k-table__key k-num" href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">{{ $order['id'] }}</a>
                                @if ($order->order_type == 'POS')
                                    <x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>
                                @endif
                                @if ($order->edited_status == 1 && $order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order?->latestEditHistory?->order_due_payment_method != 'offline_payment' && $order?->latestEditHistory?->order_due_payment_method != 'cash_on_delivery' && $order?->latestEditHistory?->order_due_amount > 0)
                                    <span title="{{ translate('customer_will_pay_due_the_amount') }}" class="k-text-subtle">
                                        <x-k.icon name="alert" :size="14" />
                                    </span>
                                @elseif ($order->edited_status == 1 && $order?->latestEditHistory?->order_return_payment_status == 'pending' && $order?->latestEditHistory?->order_return_amount > 0)
                                    <span title="{{ translate('you_need_to_return_the_excess_amount_to_the_customer.') }}" class="k-text-subtle">
                                        <x-k.icon name="refresh" :size="14" />
                                    </span>
                                @endif
                            </div>
                            @if ($order->edited_status == 1)
                                <x-k.badge tone="info" :dot="false">{{ translate('Edited') }}</x-k.badge>
                            @endif
                        </td>

                        <td class="k-text-muted">
                            <div>{{ date('d M Y', strtotime($order['created_at'])) }}</div>
                            <div class="k-text-subtle">{{ date('h:i A', strtotime($order['created_at'])) }}</div>
                        </td>

                        <td>
                            @if ($order->is_guest)
                                <strong>{{ translate('guest_customer') }}</strong>
                            @elseif ($order->customer_id == 0)
                                <strong>{{ translate('Walk-In-Customer') }}</strong>
                            @elseif ($order->customer)
                                <span class="k-row">
                                    <x-k.avatar :name="$order->customer['f_name'] . ' ' . $order->customer['l_name']" />
                                    <span class="k-table__who">
                                        <a class="k-table__key k-truncate" href="{{ route('admin.customer.view', ['user_id' => $order->customer['id']]) }}">
                                            {{ $order->customer['f_name'] . ' ' . $order->customer['l_name'] }}
                                        </a>
                                        @if ($order->customer['phone'])
                                            <a class="k-text-subtle" dir="ltr" href="tel:{{ $order->customer['phone'] }}">{{ $order->customer['phone'] }}</a>
                                        @else
                                            <a class="k-text-subtle" href="mailto:{{ $order->customer['email'] }}">{{ $order->customer['email'] }}</a>
                                        @endif
                                    </span>
                                </span>
                            @else
                                <x-k.badge tone="danger">{{ translate('Customer_not_found!') }}</x-k.badge>
                            @endif
                        </td>

                        <td>
                            @if (isset($order->seller_id) && isset($order->seller_is))
                                <a class="k-table__shop k-truncate"
                                   href="{{ $order->seller_is == 'seller' && $order->seller?->shop ? route('admin.vendors.view', ['id' => $order->seller->shop->id]) : route('admin.business-settings.inhouse-shop') }}">
                                    @if ($order->seller_is == 'seller')
                                        {{ $order->seller?->shop?->name ?? translate('Store_not_found') }}
                                    @else
                                        {{ getInHouseShopConfig(key: 'name') }}
                                    @endif
                                </a>
                            @else
                                {{ translate('Store_not_found') }}
                            @endif
                        </td>

                        <td class="k-table__num">
                            <div class="k-num">{{ orderMoney(order: $order, amount: $orderTotalPriceSummary['totalAmount']) }}</div>
                            @if ($order->payment_status == 'paid')
                                <span class="k-table__paid">{{ translate('paid') }}</span>
                            @else
                                <span class="k-table__unpaid">{{ translate('unpaid') }}</span>
                            @endif
                        </td>

                        <td>
                            @if ($status == 'all')
                                <x-k.badge :tone="$statusTone($order['order_status'])">
                                    @if ($order['order_status'] == 'processing')
                                        {{ translate('packaging') }}
                                    @elseif ($order['order_status'] == 'failed')
                                        {{ translate('failed_to_deliver') }}
                                    @else
                                        {{ translate(str_replace('_', ' ', $order['order_status'])) }}
                                    @endif
                                </x-k.badge>
                            @else
                                <span class="k-text-muted">{{ translate(str_replace('_', ' ', $order['payment_method'])) }}</span>
                            @endif
                        </td>

                        <td>
                            <div class="k-table__actions">
                                @if ($order->edited_status == 1 && $order?->edit_return_amount > 0)
                                    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon"
                                            title="{{ translate('Return_Amount') }}"
                                            data-bs-toggle="modal" data-bs-target="#returnDueAmountModal-{{ $order['id'] }}">
                                        <x-k.icon name="refresh" :size="15" />
                                    </button>
                                @endif
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('view') }}"
                                   href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">
                                    <x-k.icon name="eye" :size="15" />
                                </a>
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" target="_blank" title="{{ translate('invoice') }}"
                                   href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}">
                                    <x-k.icon name="download" :size="15" />
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (count($orders) == 0)
                <x-k.empty icon="orders" :title="translate('no_order_found')"
                           :text="$hasFilters ? translate('no_order_matches_the_filters_you_applied') : translate('orders_will_appear_here_as_soon_as_a_customer_checks_out')">
                    @if ($hasFilters)
                        <x-slot:action>
                            <x-k.button variant="secondary" :href="route('admin.orders.list', [$status])">
                                {{ translate('clear_all') }}
                            </x-k.button>
                        </x-slot:action>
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
                    <div>{!! $orders->appends($currentFilters)->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    <span id="message-date-range-text" data-text="{{ translate('invalid_date_range') }}"></span>
    <span id="js-data-example-ajax-url" data-url="{{ route('admin.orders.customers') }}"></span>

    @include('admin-views.order.partials._filter-offcanvas')

    @if ($orders->isNotEmpty())
        @foreach ($orders as $order)
            @include('admin-views.order.partials.modal.order-edit-return-amount-modal', ['order' => $order])
        @endforeach
    @endif
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/order.js') }}"></script>
    <script>
        "use strict";
        (function () {
            var view = document.querySelector('[data-k-selectable]');
            if (!view) return;

            var endpoint = @json(route('admin.orders.bulk-status'));
            var csrf = document.querySelector('meta[name="csrf-token"]');
            var labels = {
                confirm: @json(translate('change_the_status_of')),
                orders: @json(translate('orders')),
                working: @json(translate('updating_orders')),
                failed: @json(translate('could_not_update_the_orders')),
                skipped: @json(translate('skipped')),
                {{-- Null while no cancellation asks for a reason, and the question is then the one it always was. --}}
                why: @json(app(\App\Services\Approvals\RefundApproval::class)->aCancellationMayAskWhy() ? translate('type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer') : null),
            };

            view.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-k-bulk-status]');
                if (!trigger) return;

                var ids = Kohl.selectedIds(view);
                if (!ids.length) return;

                // State-changing and hard to walk back: name the count and the target
                // status before doing it.
                var status = trigger.getAttribute('data-k-bulk-status');
                var question = labels.confirm + ' ' + ids.length + ' ' + labels.orders + '?';
                var asksWhy = status === 'canceled' && labels.why !== null;
                var reason = asksWhy ? prompt(question + '\n' + labels.why) : (confirm(question) ? '' : null);
                if (reason === null) return;

                trigger.disabled = true;
                Kohl.toast({title: labels.working, tone: 'neutral', duration: 2000});

                fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
                    },
                    body: JSON.stringify(Object.assign(
                        {ids: ids, order_status: status},
                        asksWhy ? {[@json(\App\Services\Approvals\SecondApprover::REASON_FIELD)]: reason} : {}
                    ))
                })
                    .then(function (response) { return response.json(); })
                    .then(function (body) {
                        // Partial success is normal — an order failing its own guards is
                        // skipped, and the operator needs to know which and why.
                        var skipped = body.skipped || [];
                        var skippedOrders = skipped.length
                            ? labels.skipped + ': #' + skipped.map(function (s) { return asksWhy ? s.id + ' ' + s.reason : s.id; }).join(', #')
                            : null;

                        // Money somebody still has to give back by hand stays on the screen until it is read: a toast leaves with the page.
                        if (body.refund_is_owed) {
                            Swal.fire({
                                icon: 'warning',
                                text: skippedOrders ? body.message + '. ' + skippedOrders : body.message,
                            }).then(function () { location.reload(); });
                            return;
                        }

                        Kohl.toast({
                            title: body.message || labels.failed,
                            text: skippedOrders,
                            tone: body.status === 1 ? (skipped.length ? 'warning' : 'success') : 'danger',
                        });
                        if (body.updated) setTimeout(function () { location.reload(); }, 1200);
                        else trigger.disabled = false;
                    })
                    .catch(function () {
                        Kohl.toast({title: labels.failed, tone: 'danger'});
                        trigger.disabled = false;
                    });
            });
        })();
    </script>
@endpush