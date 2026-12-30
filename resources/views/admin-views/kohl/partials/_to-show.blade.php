@use('App\Services\Panel\OrderOfAList')
@php
    $orders = [
        ['id' => '100249', 'name' => 'سارة الأمير', 'at' => now()->subHours(5), 'status' => 'delivered', 'said' => translate('delivered'), 'total' => 320.00],
        ['id' => '100248', 'name' => 'نورة سالم', 'at' => now()->subDay(), 'status' => 'processing', 'said' => translate('processing'), 'total' => 210.00],
        ['id' => '100247', 'name' => 'Layla Haddad', 'at' => now()->subDays(3), 'status' => 'pending', 'said' => translate('pending'), 'total' => 125.00],
        ['id' => '100246', 'name' => 'Mona Khalil', 'at' => now()->subDays(4), 'status' => 'canceled', 'said' => translate('canceled'), 'total' => 85.00],
    ];
    $sorting = OrderOfAList::asked(request: request(), columns: ['number' => ['at', OrderOfAList::DAYS], 'total' => ['total', OrderOfAList::FIGURES]], byItself: '-number');
    $orders = collect($orders)->sortBy(callback: $sorting->column === 'total' ? 'total' : 'at', descending: $sorting->isTurned)->values()->all();
@endphp
@component('admin-views.kohl.partials._specimen', ['name' => 'data-view', 'says' => translate('a_list_to_search_filter_and_work_through'), 'use' => '&lt;x-k.data-view :title="…" :count="$rows->total()" :selectable="true">…&lt;table class="k-table k-table--folds">…&lt;/x-k.data-view>', 'wide' => true, 'on' => 'k-specimen__stage--bare'])
    <x-k.data-view :title="translate('orders')" :count="4" :selectable="true" :order="$sorting" :names="['number' => translate('date'), 'total' => translate('total')]" :searchPlaceholder="translate('search_by_order_id')">
        <x-slot:tabs>
            <a class="k-tab" href="#k-to-show" aria-selected="true">{{ translate('all') }}<span class="k-tab__count k-num">4</span></a>
            <a class="k-tab" href="#k-to-show" aria-selected="false">{{ translate('pending') }}<span class="k-tab__count k-num">1</span></a>
            <a class="k-tab" href="#k-to-show" aria-selected="false">{{ translate('delivered') }}<span class="k-tab__count k-num">1</span></a>
        </x-slot:tabs>
        <x-slot:actions>
            <x-k.button variant="secondary" icon="filter">{{ translate('filter') }}</x-k.button>
            <x-k.button variant="secondary" icon="download">{{ translate('export') }}</x-k.button>
        </x-slot:actions>
        <x-slot:filters>
            <x-k.chip :key="translate('store')">LAVKOO</x-k.chip>
            <x-k.chip :key="translate('date')">{{ translate('last_30_days') }}</x-k.chip>
        </x-slot:filters>
        <x-slot:bulk>
            <x-k.button variant="secondary" size="sm" icon="check">{{ translate('mark_as_shipped') }}</x-k.button>
            <x-k.button variant="danger" size="sm" icon="trash">{{ translate('cancel_orders') }}</x-k.button>
        </x-slot:bulk>
        <table class="k-table k-table--folds k-lines-table">
            <thead>
            <tr>
                <th class="k-cell--pick"><input type="checkbox" data-k-select-all aria-label="{{ translate('select_all') }}"></th>
                <th>{{ translate('customer') }}</th>
                <x-k.sort :order="$sorting" by="number">{{ translate('order') }}</x-k.sort>
                <th>{{ translate('status') }}</th>
                <x-k.sort :order="$sorting" by="total" class="k-table__num">{{ translate('total') }}</x-k.sort>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($orders as $order)
                <tr style="--k-share: {{ round($order['total'] / 3.2, 1) }}; --k-bar: var(--p-em)">
                    <td class="k-cell--pick"><input type="checkbox" data-k-row-select value="{{ $order['id'] }}" aria-label="{{ translate('select_order') }} {{ $order['id'] }}"></td>
                    <td class="k-cell--key"><span class="k-row"><x-k.avatar :name="$order['name']" /><b dir="auto">{{ $order['name'] }}</b></span></td>
                    <td><span class="k-num">{{ $order['id'] }}</span> <time class="k-quiet">{{ dateForItsReaders($order['at'], 'j F') }}</time></td>
                    <td class="k-cell--state"><x-k.state :status="$order['status']">{{ $order['said'] }}</x-k.state></td>
                    <td class="k-table__num k-cell--sum">{{ setCurrencySymbol(amount: $order['total'], currencyCode: 'SAR') }}</td>
                    <td class="k-cell--do"><x-k.button variant="ghost" size="sm" icon="edit" :aria-label="translate('edit')" data-k-drawer-open="k-demo-drawer" /></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </x-k.data-view>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'stages', 'says' => translate('how_far_an_order_has_come'), 'use' => '&lt;x-k.stages :status="$order->order_status" :moments="$moments" />', 'wide' => true])
    <x-k.stages status="processing" :moments="['pending' => now()->subHours(9), 'confirmed' => now()->subHours(7), 'processing' => now()->subHours(2)]" />
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'journey', 'says' => translate('the_road_of_all_orders_with_a_stop_for_every_step'), 'use' => '&lt;x-k.journey :steps="$steps" :exits="$exits" />', 'wide' => true])
    <x-k.journey :steps="[
        ['label' => translate('pending'), 'count' => 24, 'href' => '#k-to-show'], ['label' => translate('confirmed'), 'count' => 18, 'href' => '#k-to-show'], ['label' => translate('packaging'), 'count' => 12, 'href' => '#k-to-show'],
        ['label' => translate('out_for_delivery'), 'count' => 31, 'href' => '#k-to-show'], ['label' => translate('delivered'), 'count' => 214, 'href' => '#k-to-show'],
    ]" :exits="[['label' => translate('canceled'), 'count' => 6, 'href' => '#k-to-show', 'after' => 1], ['label' => translate('returned'), 'count' => 3, 'href' => '#k-to-show', 'after' => 4]]" />
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'attention', 'says' => translate('what_waits_for_a_hand_the_first_is_the_lamp_of_the_page'), 'use' => '&lt;x-k.attention :items="[[\'count\' => 24, \'text\' => …, \'href\' => …]]" />', 'wide' => true])
    <x-k.attention :items="[
        ['count' => 24, 'text' => translate('orders'), 'href' => '#k-to-show', 'leads' => true, 'scene' => 'parcel'],
        ['count' => 5, 'text' => translate('running_low'), 'href' => '#k-to-show', 'tone' => 'warning'],
        ['count' => 2, 'text' => translate('refund_request'), 'href' => '#k-to-show', 'tone' => 'danger'],
    ]" />
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'totals, stat', 'says' => translate('several_figures_in_one_strip'), 'use' => '&lt;x-k.totals :items="[[\'label\' => …, \'value\' => …]]" />', 'wide' => true])
    <x-k.totals :items="[
        ['label' => translate('orders'), 'value' => '1,248', 'icon' => 'orders'],
        ['label' => translate('customers'), 'value' => '8,549', 'icon' => 'customers'],
        ['label' => translate('conversion_rate'), 'value' => '3.45%', 'icon' => 'reports', 'note' => translate('vs_last_30_days')],
    ]" />
    <div class="k-stats">
        <x-k.stat :label="translate('orders')" value="1,248" icon="orders" :delta="12.4" :caption="translate('vs_last_30_days')" />
        <x-k.stat :label="translate('customers')" value="8,549" icon="customers" :delta="-3.1" :caption="translate('vs_last_30_days')" />
        <x-k.stat :label="translate('conversion_rate')" value="3.45%" icon="reports" :delta="0" :caption="translate('unchanged')" />
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'badge, chip', 'says' => translate('each_status_carries_a_dot_as_well_as_a_colour_so_it_survives_greyscale_and_colour_blind_vision'), 'use' => '&lt;x-k.badge tone="success">…&lt;/x-k.badge>'])
    <div class="k-specimen__row">
        <x-k.badge tone="success">{{ translate('delivered') }}</x-k.badge>
        <x-k.badge tone="warning">{{ translate('pending') }}</x-k.badge>
        <x-k.badge tone="danger">{{ translate('canceled') }}</x-k.badge>
        <x-k.badge tone="info">{{ translate('processing') }}</x-k.badge>
        <x-k.badge tone="accent">{{ translate('new') }}</x-k.badge>
        <x-k.badge>{{ translate('draft') }}</x-k.badge>
        <x-k.chip :key="translate('status')">{{ translate('pending') }}</x-k.chip>
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'ticket', 'says' => translate('a_coupon_with_its_part_to_tear_off'), 'use' => '&lt;x-k.ticket off="15%" :name="…" code="LAVKOO15" />'])
    <x-k.ticket off="15%" :name="translate('night_serum')" :for="translate('All_Customers')" code="LAVKOO15" :rows="[[translate('Total_Used'), '124']]" />
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'meter, term', 'says' => translate('how_much_of_a_limit_is_used_and_how_long_it_lasts'), 'use' => '&lt;x-k.meter :value="$used" :of="$limit" /> &lt;x-k.term :from="$start" :to="$end" />'])
    <div class="k-stack">
        <x-k.meter :value="42" :of="100" />
        <x-k.meter :value="88" :of="100" />
        <x-k.meter :value="100" :of="100" />
        <x-k.term :from="now()->subDays(9)" :to="now()->addDays(5)" />
        <x-k.term :from="now()->addDays(3)" :to="now()->addDays(12)" />
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'story, moment', 'says' => translate('what_happened_one_under_the_other'), 'use' => '&lt;x-k.story>&lt;x-k.moment :name="…" :when="…" state="now" />&lt;/x-k.story>'])
    <x-k.story>
        <x-k.moment :name="translate('out_for_delivery')" :when="dateForItsReaders(now(), 'j F')" state="now" icon="truck" />
        <x-k.moment :name="translate('packaging')" :when="dateForItsReaders(now()->subDay(), 'j F')" />
        <x-k.moment :name="translate('confirmed')" :when="dateForItsReaders(now()->subDays(2), 'j F')" />
    </x-k.story>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'facts, steps', 'says' => translate('what_it_is_called_and_the_work_in_its_order'), 'use' => '&lt;x-k.facts :items="[[…, …]]" /> &lt;x-k.steps :items="[…]" :at="1" />'])
    <x-k.facts :items="[[translate('brand'), 'LAVKOO'], [translate('category'), translate('skincare')], [translate('stock'), '124']]" />
    <x-k.steps :items="[translate('choose_a_picture'), translate('price'), translate('published')]" :at="1" />
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'plate', 'says' => translate('a_brand_or_a_provider_on_a_plate_of_ivory'), 'use' => '&lt;x-k.plate :name="…" :logo="…" :lit="true" />', 'on' => 'k-specimen__stage--two'])
    <x-k.plate name="LAVKOO" :logo="dynamicAsset(path: 'public/assets/lavkoo/scenes/rings.webp')" :lit="true" :note="translate('active')" :level="4" />
    <x-k.plate name="LAVKOO" :logo="dynamicAsset(path: 'public/assets/lavkoo/scenes/rings_apart.webp')" :note="translate('inactive')" :level="4" />
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => '.k-tree', 'says' => translate('categories_or_places_with_what_lies_in_them'), 'use' => '&lt;ul class="k-tree">&lt;li>&lt;span class="k-tree__row">…&lt;/span>&lt;ul>…&lt;/ul>&lt;/li>&lt;/ul>'])
    <ul class="k-tree">
        <li><span class="k-tree__row">{{ translate('skincare') }}</span>
            <ul><li><span class="k-tree__row">{{ translate('night_serum') }}</span></li><li><span class="k-tree__row">{{ translate('face_cream') }}</span></li></ul>
        </li>
        <li><span class="k-tree__row">{{ translate('fragrance') }}</span></li>
    </ul>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => '.k-matrix', 'says' => translate('who_may_do_what'), 'use' => '&lt;div class="k-matrix">&lt;table>…&lt;/table>&lt;/div>'])
    <div class="k-matrix">
        <table>
            <thead><tr><th></th><th>{{ translate('view') }}</th><th>{{ translate('edit') }}</th></tr></thead>
            <tbody>
            @foreach (['orders' => translate('orders'), 'products' => translate('products'), 'customers' => translate('customers')] as $right => $name)
                <tr><th scope="row">{{ $name }}</th><td><input type="checkbox" checked aria-label="{{ $name }} {{ translate('view') }}"></td><td><input type="checkbox" @checked($right === 'orders') aria-label="{{ $name }} {{ translate('edit') }}"></td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'empty', 'says' => translate('nothing_there_yet_and_the_way_on'), 'use' => '&lt;x-k.empty scene="bag_empty" :title="…" :text="…">&lt;x-slot:action>…&lt;/x-slot:action>&lt;/x-k.empty>'])
    <x-k.empty scene="bag_empty" :title="translate('no_orders_yet')" :text="translate('orders_will_appear_here_as_soon_as_a_customer_checks_out')">
        <x-slot:action><x-k.button variant="primary" icon="plus">{{ translate('create_a_test_order') }}</x-k.button></x-slot:action>
    </x-k.empty>
@endcomponent
@component('admin-views.kohl.partials._specimen', ['name' => 'waiting, skeleton', 'says' => translate('the_two_rings_run_while_something_is_fetched'), 'use' => '&lt;x-k.waiting /> &lt;x-k.skeleton variant="row" :count="3" />'])
    <div class="k-specimen__waits k-waits"><x-k.waiting /></div>
    <x-k.skeleton variant="title" />
    <x-k.skeleton variant="row" :count="2" />
    <div class="k-failed"><span>{{ translate('it_did_not_open') }}</span><x-k.button variant="secondary" size="sm" icon="refresh">{{ translate('once_more') }}</x-k.button></div>
@endcomponent
