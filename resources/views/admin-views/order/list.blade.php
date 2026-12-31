@extends('layouts.admin.app')

@section('title', translate('order_List'))

@section('content')
    @php
        use App\Models\OrderStaffNote;
        use App\Services\Documents\PapersOfOrders;
        use App\Services\Orders\NotesOfTheStaff;
        use App\Services\Storefront\StorefrontChoice;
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

        // Everything the parts of the road, the export link and the pagination have to carry, so that
        // each of them shows the rows this list is narrowed to.
        $currentFilters = array_filter([
            'delivery_man_id'          => request('delivery_man_id'),
            'from'                     => $from,
            'to'                       => $to,
            'filter'                   => $filter,
            'searchValue'              => $searchValue,
            'seller_id'                => request('seller_id'),
            'customer_id'              => $customerId,
            'date_type'                => $dateType,
            'payment_status'           => $paymentPaidStatus,
            'order_current_status'     => $orderStatus,
            'order_amount_settlement'  => request('order_amount_settlement'),
            'order_types'              => $orderTypes,
            'storefront'               => $market,
            'courier_says'             => $courierSays,
            NotesOfTheStaff::FILTER    => requestString(NotesOfTheStaff::FILTER),
        ], fn ($value) => !in_array($value, [null, '', [], 'all'], true));

        $list = fn (array $filters, ?string $part = null): string => route('admin.orders.list', ['status' => $part ?? $status] + $filters + $sorting->inTheAddress());
        $without = fn (string ...$names): array => array_diff_key($currentFilters, array_flip($names));

        $stage = fn (string $key, string $label, string $counted): array => ['key' => $key, 'label' => $label, 'count' => $allOrdersInfo[$counted], 'href' => $list($without('order_current_status'), $key)];
        $stages = [
            $stage('pending', translate('Pending'), 'pending_order'),
            $stage('confirmed', translate('Confirmed'), 'confirmed_order'),
            $stage('processing', translate('Packaging'), 'processing_order'),
            $stage('out_for_delivery', translate('Out_For_Delivery'), 'out_for_delivery_order'),
            $stage('delivered', translate('Delivered'), 'delivered_order'),
        ];
        $exits = [
            $stage('canceled', translate('Canceled'), 'canceled_order') + ['after' => 0],
            $stage('failed', translate('Failed_to_Deliver'), 'failed_order') + ['after' => 3],
            $stage('returned', translate('Returned'), 'returned_order') + ['after' => 4],
        ];
        $placeNames = array_column([...$stages, ...$exits], 'label', 'key');

        // The filters that are asked for most stand open, one press each; the rest is behind the button.
        $quick = array_filter([
            [translate('Today'), ['date_type' => 'today']],
            [translate('this_Week'), ['date_type' => 'this_week']],
            [translate('Paid'), ['payment_status' => ['paid']]],
            [translate('Unpaid'), ['payment_status' => ['unpaid']]],
            in_array($status, ['all', 'delivered'], true) && !request()->has('delivery_man_id') ? [translate('POS'), ['order_types' => ['pos']]] : null,
        ]);
        $saidByTheCourier = ['delivered' => translate('the_courier_says_delivered'), 'canceled' => translate('the_courier_says_called_off')];
        $saidAndWaiting = array_intersect_key($saidByTheCourier, $finishedByTheCourier + ($courierSays ? [$courierSays => 0] : []));
        $isAsked = fn (array $wanted): bool => array_intersect_key($currentFilters, $wanted) == $wanted;
        $openlyAsked = array_merge(...array_column(array_filter($quick, fn (array $one): bool => $isAsked($one[1])), 1));

        // What the list is narrowed to, in the words of the filter itself: [what it is called, what is asked, what goes with it when it is taken out].
        $say = fn (mixed $values, array $names): string => implode(' / ', array_map(fn ($value) => $names[$value] ?? $value, Arr::wrap($values)));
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
            'filter' => [translate('Show_Order_For'), $say($filter, ['admin' => translate('In-house_Order'), 'seller' => translate('Vendor_Order')])],
            'seller_id' => [translate('Vendor'), $sellers->firstWhere('id', request('seller_id'))?->shop?->name ?? getInHouseShopConfig(key: 'name')],
            'order_current_status' => [translate('Order_Status'), $say($orderStatus, $placeNames)],
            'order_amount_settlement' => [translate('Edit_Order_Amount_Settlement'), $say(request('order_amount_settlement', []), ['return' => translate('Has_Return_Amount'), 'due' => translate('Has_due_Amount')])],
            'customer_id' => [translate('Customer'), is_object($customer) ? nameForItsReaders($customer['f_name'] . ' ' . $customer['l_name']) : $customerId],
            NotesOfTheStaff::FILTER => [translate('phone'), $say(requestString(NotesOfTheStaff::FILTER), [OrderStaffNote::CONFIRMED => translate('confirmed_by_phone'), NotesOfTheStaff::NOT_CONFIRMED => translate('not_confirmed_yet')])],
            'storefront' => [translate('market'), $market ? StorefrontChoice::nameOf(country: $market) : null],
            'courier_says' => [translate('waits_for_you'), $saidByTheCourier[$courierSays] ?? null],
            'delivery_man_id' => [translate('delivery_man'), $deliveryMan ? $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'] : request('delivery_man_id')],
        ]);
        $applied = array_diff_key(array_intersect_key($applied, $currentFilters), $openlyAsked);

        // A bulk action may only set statuses that need no per-order input; the
        // endpoint enforces the same list.
        $calls = app(NotesOfTheStaff::class)->callsOf(orderIds: $orders->pluck('id')->all());
        $nameOnTheLine = fn (?object $line): string => (string) (json_decode((string) $line?->getRawOriginal('product_details'), true)['name'] ?? translate('not_found'));
        $bulkStatuses = [
            'confirmed'        => translate('Confirmed'),
            'processing'       => translate('Packaging'),
            'out_for_delivery' => translate('Out_For_Delivery'),
            'delivered'        => translate('Delivered'),
            'canceled'         => translate('Canceled'),
        ];
        // Beside what the courier reported there is one thing to say yes to.
        $bulkStatuses = $courierSays ? array_intersect_key($bulkStatuses, [$courierSays => true]) : $bulkStatuses;
    @endphp

    <x-k.area name="orders" />
    <div class="content container-fluid">
        <x-k.page-header :title="$statusHeading">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download"
                            :href="route('admin.orders.export-excel', ['status' => $status] + $currentFilters + $sorting->inTheAddress())">
                    {{ translate('export') }}
                </x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.journey :all="['label' => translate('all'), 'count' => $allOrdersInfo['all_orders'], 'href' => $list($currentFilters, 'all')]"
                     :at="$status" :steps="$stages" :exits="$exits" aria-label="{{ translate('where_the_orders_are') }}" />

        @if ($waiting)
            @include('admin-views.order.partials._waiting', ['waiting' => $waiting, 'list' => $list, 'without' => $without])
        @endif

        <x-k.data-view :selectable="true" :order="$sorting" :names="['number' => translate('order_Date'), 'amount' => translate('amount')]"
                       searchName="searchValue" :searchValue="$searchValue"
                       :searchPlaceholder="translate('search_by_order_number_name_or_phone')">

            <x-slot:quick>
                @foreach ($quick as [$label, $wanted])
                    @php $isOn = $isAsked($wanted); @endphp
                    <a class="k-quick" @if ($isOn) aria-current="true" @endif
                       href="{{ $list($isOn ? $without(...array_keys($wanted)) : $wanted + $without(...array_keys($wanted), ...(isset($wanted['date_type']) ? ['from', 'to'] : []))) }}">{{ $label }}</a>
                @endforeach
                @foreach ($saidAndWaiting as $report => $label)
                    <a class="k-quick" @if ($courierSays === $report) aria-current="true" @endif
                       href="{{ $courierSays === $report ? $list($without('courier_says')) : $list(['courier_says' => $report] + $without('courier_says', 'order_current_status'), 'all') }}">{{ $label }} <span class="k-count k-num">{{ number_format($finishedByTheCourier[$report] ?? 0) }}</span></a>
                @endforeach
            </x-slot:quick>

            <x-slot:actions>
                <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas"
                            data-bs-target="#offcanvasOrderFilter">
                    {{ translate('Filter') }}
                    {{-- A filtered list that looks unfiltered is how people misread a report. --}}
                    @if ($applied)<span class="k-count k-num">{{ count($applied) }}</span>@endif
                </x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as $name => [$label, $asked])
                        <x-k.chip :key="$label" :without="$list($without($name, ...($name === 'date_type' ? ['from', 'to'] : [])))">{{ $asked }}</x-k.chip>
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
                @foreach ([PapersOfOrders::INVOICES => ['receipt', translate('print_invoices')], PapersOfOrders::SLIPS => ['clipboard', translate('packing_slips')], PapersOfOrders::LABELS => ['tag', translate('print_labels')]] as $kind => [$icon, $label])
                    <x-k.button variant="secondary" size="sm" :icon="$icon" data-k-bulk-print="{{ route('admin.orders.papers', ['kind' => $kind]) }}">{{ $label }}</x-k.button>
                @endforeach
            </x-slot:bulk>

            <table class="k-table k-table--folds k-parcels" id="order-table">
                <thead>
                <tr>
                    <th class="k-cell--pick">
                        <input type="checkbox" data-k-select-all aria-label="{{ translate('select_all') }}">
                    </th>
                    <x-k.sort :order="$sorting" by="number">{{ translate('order') }}</x-k.sort>
                    <th class="k-cell--goods">{{ translate('products') }}</th>
                    <th class="k-parcel__ends">{{ translate('from_the_shop_to_the_customer') }}</th>
                    <x-k.sort :order="$sorting" by="amount" class="k-parcel__money">{{ translate('amount') }}</x-k.sort>
                    @if ($status == 'all')
                        <th class="k-cell--state">{{ translate('status') }}</th>
                    @elseif ($waiting)
                        <th class="k-cell--state">{{ translate('time_in_the_line') }}</th>
                    @endif
                    <th class="k-cell--do"></th>
                </tr>
                </thead>

                <tbody data-k-rows>
                @foreach ($orders as $key => $order)
                    @php
                        $orderTotalPriceSummary = OrderManager::getOrderTotalPriceSummary(order: $order);
                        $placedOn = Carbon::parse($order['created_at']);
                        $goods = $order->details;
                    @endphp
                    <tr class="status-{{ $order['order_status'] }} class-all" data-k-row="{{ $order['id'] }}"
                        data-k-side="{{ route('admin.orders.quick-view', ['id' => $order['id'], 'moves' => 1]) }}" data-k-side-page="{{ route('admin.orders.details', ['id' => $order['id']]) }}"
                        data-k-side-title="{{ translate('order') }} {{ $order['id'] }}" data-k-side-name="{{ $order['id'] }}" data-k-status="{{ $order['order_status'] }}">
                        <td class="k-cell--pick">
                            <input type="checkbox" data-k-row-select value="{{ $order['id'] }}"
                                   aria-label="{{ translate('select_order') }} {{ $order['id'] }}">
                        </td>

                        <td class="k-cell--key">
                            <span class="k-row k-row--tight">
                                <a class="k-table__key k-num" href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">{{ $order['id'] }}</a>
                                @if ($order->order_type == 'POS')
                                    <x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>
                                @endif
                                @if ($order->edited_status == 1)
                                    <x-k.badge tone="info" :dot="false">{{ translate('Edited') }}</x-k.badge>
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
                                @if ($calls->has($order['id']))
                                    @php $call = $calls[$order['id']] === OrderStaffNote::CONFIRMED ? ['success', translate('confirmed_by_phone')] : ['warning', translate('the_customer_did_not_answer')]; @endphp
                                    <x-k.badge :tone="$call[0]" :dot="false" title="{{ $call[1] }}"><x-k.icon name="phone" :size="13" :label="$call[1]" /></x-k.badge>
                                @endif
                                @if ($status != 'all')<span data-k-state></span>@endif
                            </span>
                            <time class="k-table__under" datetime="{{ $placedOn->toIso8601String() }}" title="{{ dateForItsReaders($placedOn, 'l j F Y, g:i A') }}">{{ dateForItsReaders($placedOn, $placedOn->isToday() ? 'g:i A' : ($placedOn->isCurrentYear() ? 'j M, g:i A' : 'j M Y')) }}</time>
                        </td>

                        <td class="k-cell--goods">
                            <span class="k-parcel__goods">
                                <span class="k-goods">
                                    @foreach ($goods->take(3) as $line)
                                        <img src="{{ getStorageImages(path: $line->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="42" height="52" loading="lazy" data-k-flies>
                                    @endforeach
                                </span>
                                <span class="k-parcel__what">
                                    <b dir="auto">{{ $goods->first()?->productAllStatus?->nameForItsReader() ?? $nameOnTheLine($goods->first()) }}</b>
                                    <small>
                                        <span class="k-goods__many k-num" title="{{ translate('quantity') }}">× {{ $goods->sum('qty') }}</span>
                                        @if ($goods->count() > 1)<span>{{ translate('and_others') }}: <span class="k-num">{{ $goods->count() - 1 }}</span></span>@endif
                                    </small>
                                </span>
                            </span>
                        </td>

                        <td class="k-parcel__ends">
                            <span class="k-parcel__end">
                                <x-k.icon name="store" :size="16" />
                            @if (isset($order->seller_id) && isset($order->seller_is))
                                <a class="k-table__shop k-truncate" dir="auto"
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
                        
                            </span>
                            <span class="k-parcel__end">
                                <x-k.icon name="home" :size="16" />
                                <span class="k-parcel__who">
                            @if ($order->is_guest)
                                <strong>{{ translate('guest_customer') }}</strong>
                            @elseif ($order->customer_id == 0)
                                <strong>{{ translate('Walk-In-Customer') }}</strong>
                            @elseif ($order->customer)
                                <a class="k-table__key k-truncate" dir="auto" href="{{ route('admin.customer.view', ['user_id' => $order->customer['id']]) }}">
                                    {{ $order->customer['f_name'] . ' ' . $order->customer['l_name'] }}
                                </a>
                                @if ($order->customer['phone'])
                                    <a class="k-table__under" dir="ltr" href="tel:{{ $order->customer['phone'] }}">{{ $order->customer['phone'] }}</a>
                                @else
                                    <a class="k-table__under" href="mailto:{{ $order->customer['email'] }}">{{ $order->customer['email'] }}</a>
                                @endif
                            @else
                                <x-k.badge tone="danger">{{ translate('Customer_not_found!') }}</x-k.badge>
                            @endif
                        
                                </span>
                            </span>
                        </td>

                        <td class="k-parcel__money">
                            <b class="k-num">{{ orderMoney(order: $order, amount: $orderTotalPriceSummary['totalAmount']) }}</b>
                            @if ($order->payment_status == 'paid')
                                <span class="k-pay is-paid" title="{{ translate(str_replace('_', ' ', $order['payment_method'])) }}"><i aria-hidden="true"></i><span class="k-pay__words"><span>{{ translate('paid') }}</span>
                            @else
                                <span class="k-pay" title="{{ translate(str_replace('_', ' ', $order['payment_method'])) }}"><i aria-hidden="true"></i><span class="k-pay__words"><span>{{ translate('unpaid') }}</span>
                            @endif
                                <small>{{ translate(str_replace('_', ' ', $order['payment_method'])) }}</small></span></span>
                        
                        </td>

                        @if ($status == 'all')
                            <td class="k-cell--state">
                                <span data-k-state>
                                <x-k.state :status="$order['order_status']">
                                    @if ($order['order_status'] == 'processing')
                                        {{ translate('packaging') }}
                                    @elseif ($order['order_status'] == 'failed')
                                        {{ translate('failed_to_deliver') }}
                                    @else
                                        {{ translate(str_replace('_', ' ', $order['order_status'])) }}
                                    @endif
                                </x-k.state>
                                </span>
                                <i class="k-parcel__way" aria-hidden="true"></i>
                            </td>
                        @elseif ($waiting)
                            @php $days = (int) $placedOn->copy()->startOfDay()->diffInDays(now()->startOfDay()); @endphp
                            <td class="k-cell--state">
                                <b class="k-parcel__waits">{{ match ($days) { 0 => translate('less_than_a_day'), 1 => translate('one_day'), 2 => translate('two_days'), default => countOf(of: 'day', count: $days) } }}</b>
                                <i class="k-parcel__wait" style="--k-part:{{ min(100, $days / 14 * 100) }}" aria-hidden="true"></i>
                            </td>
                        @endif

                        <td class="k-cell--do">
                            <div class="k-table__actions">
                                @if ($order->edited_status == 1 && $order?->edit_return_amount > 0)
                                    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon"
                                            title="{{ translate('Return_Amount') }}"
                                            data-bs-toggle="modal" data-bs-target="#returnDueAmountModal-{{ $order['id'] }}">
                                        <x-k.icon name="refresh" :size="16" />
                                    </button>
                                @endif
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" target="_blank" title="{{ translate('invoice') }}"
                                   href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}">
                                    <x-k.icon name="download" :size="16" />
                                </a>
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('view') }}" data-k-side-open aria-controls="k-side" aria-expanded="false"
                                   href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">
                                    <x-k.icon name="eye" :size="16" />
                                </a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            @if (count($orders) == 0)
                <x-k.empty :scene="$currentFilters ? 'search_none' : 'bag_empty'" :title="translate('no_order_found')"
                           :text="$currentFilters ? translate('no_order_matches_the_filters_you_applied') : translate('orders_will_appear_here_as_soon_as_a_customer_checks_out')">
                    @if ($currentFilters)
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
                    <div>{!! $orders->appends($currentFilters + $sorting->inTheAddress())->links() !!}</div>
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
                confirm: @json(translate('change_the_status_of_the_:count_chosen_orders')),
                working: @json(translate('updating_orders')),
                failed: @json(translate('could_not_update_the_orders')),
                skipped: @json(translate('skipped')),
                {{-- Null while no cancellation asks for a reason, and the question is then the one it always was. --}}
                why: @json(app(\App\Services\Approvals\RefundApproval::class)->aCancellationMayAskWhy() ? translate('type_why_this_order_is_cancelled_its_money_goes_back_to_the_customer') : null),
            };

            // Both the bar over the list and the panel beside it send orders on through here. `after` is what follows where the page stays as it is.
            var move = function (ids, status, trigger, reason, after) {
                var asksWhy = status === 'canceled' && labels.why !== null;

                trigger.disabled = true;
                if (!after) Kohl.toast({title: labels.working, tone: 'neutral', duration: 2000});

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
                            ? labels.skipped + ': #' + skipped.map(function (s) { return asksWhy || after ? s.id + ' ' + s.reason : s.id; }).join(', #')
                            : null;

                        // Money somebody still has to give back by hand stays on the screen until it is read: a toast leaves with the page.
                        if (body.refund_is_owed) {
                            Swal.fire({
                                icon: 'warning',
                                text: skippedOrders ? body.message + '. ' + skippedOrders : body.message,
                            }).then(function () { location.reload(); });
                            return;
                        }

                        if (after && body.updated) return after();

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
            };

            view.addEventListener('click', function (event) {
                var printer = event.target.closest('[data-k-bulk-print]');
                var chosen = printer ? Kohl.selectedIds(view) : [];
                if (!chosen.length) return;

                window.open(printer.getAttribute('data-k-bulk-print') + '&' + chosen.map(function (id) { return 'ids[]=' + encodeURIComponent(id); }).join('&'), '_blank');
            });

            view.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-k-bulk-status]');
                if (!trigger) return;

                var ids = Kohl.selectedIds(view);
                if (!ids.length) return;

                // State-changing and hard to walk back: name the count and the target
                // status before doing it.
                var status = trigger.getAttribute('data-k-bulk-status');
                var question = labels.confirm.replace(':count', ids.length);
                var asksWhy = status === 'canceled' && labels.why !== null;
                var reason = asksWhy ? prompt(question + '\n' + labels.why) : (confirm(question) ? '' : null);
                if (reason === null) return;

                move(ids, status, trigger, reason);
            });

            // The road over the list counts again as the server does, and the list itself stays where it is read.
            var countAgain = function () {
                fetch(location.href).then(function (answer) { return answer.text(); }).then(function (text) {
                    var page = new DOMParser().parseFromString(text, 'text/html');
                    document.querySelectorAll('[data-k-stage]').forEach(function (figure) {
                        var now = page.querySelector('[data-k-stage="' + figure.dataset.kStage + '"]');
                        if (now && now.textContent !== figure.textContent) lavkooPanels.turn(figure, now.textContent);
                    });
                });
            };
            document.getElementById('k-side').addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-k-move]');
                if (!trigger) return;
                move([trigger.value], trigger.dataset.kMove, trigger, '', function () {
                    trigger.classList.add('is-done');
                    setTimeout(lavkooPanels.side.again, lavkooPanels.isStill() ? 0 : 620);
                    countAgain();
                });
            });
            document.addEventListener('k-side:filled', function (event) {
                var place = event.detail.row.querySelector('[data-k-state]');
                var isMoved = event.detail.said.status !== event.detail.row.dataset.kStatus;
                if (place && isMoved) place.innerHTML = event.detail.said.state;
                event.detail.row.dataset.kStatus = event.detail.said.status;
            });
        })();
    </script>
@endpush