@php
    $days = collect(range(27, 0))->map(static fn (int $ago): \Illuminate\Support\Carbon => now()->subDays($ago)->startOfDay());
    $wave = static fn (int $place, int $shift): int => (int) round(5200 + 2600 * sin(($place + $shift) / 3.1) + 900 * cos($place * 1.7) + $place * 90);
    $sky = [
        'words' => translate('last_30_days'),
        'labels' => $days->map(static fn ($day): string => dateForItsReaders($day, 'j F'))->all(),
        'marks' => $days->map(static fn ($day): string => $day->format('j'))->all(),
        'before_labels' => $days->map(static fn ($day): string => dateForItsReaders($day->copy()->subDays(28), 'j F'))->all(),
        'before_marks' => $days->map(static fn ($day): string => $day->copy()->subDays(28)->format('j'))->all(),
        'values' => $days->keys()->map(static fn (int $place): int => $wave($place, 0))->all(),
        'before' => $days->keys()->map(static fn (int $place): int => (int) round($wave($place, 4) * .82))->all(),
        'orders' => $days->keys()->map(static fn (int $place): int => (int) round($wave($place, 0) / 190))->all(),
        'orders_before' => $days->keys()->map(static fn (int $place): int => (int) round($wave($place, 4) * .82 / 190))->all(),
    ];
    $week = collect(range(0, 6))->map(static fn (int $day): string => dateForItsReaders(now()->startOfWeek()->addDays($day), 'D'))->all();
    $hours = collect(range(0, 6))->map(static fn (int $day): array => collect(range(0, 23))->map(static fn (int $hour): int => max(0, (int) round(9 * sin(($hour - 8) / 5) + 5 * sin(($day + $hour) / 2) )))->all())->all();
    $data = [
        'sky' => $sky,
        'heat' => ['orders' => $hours, 'days' => $week],
        'words' => [
            'sales' => translate('sales'), 'orders' => translate('orders'), 'total' => translate('total'), 'commission' => translate('commission'), 'shipping' => translate('shipping'), 'tax' => translate('tax'), 'discount' => translate('Discount'),
            'skincare' => translate('skincare'), 'fragrance' => translate('fragrance'), 'makeup' => translate('makeup'), 'hair' => translate('hair_care'), 'full' => translate('full'), 'low' => translate('running_low'), 'gone' => translate('sold_out'),
            'category' => translate('category'), 'website' => translate('Website'), 'app' => translate('App'), 'each' => translate('one_bottle_stands_for_count_products'), 'before' => translate('the_period_before'),
        ],
    ];
@endphp
<div class="k-drawings" data-k-drawings="{{ json_encode($data) }}">
    @component('admin-views.kohl.partials._specimen', ['name' => 'skyline(host)', 'says' => translate('a_period_and_the_one_before_it'), 'use' => 'lavkooPanels.skyline(host).show({ labels, values, before, … })', 'wide' => true, 'on' => 'k-night k-specimen__stage--sky'])
        <div data-k-draws="skyline"></div>
    @endcomponent
    @component('admin-views.kohl.partials._specimen', ['name' => 'ring(host)', 'says' => translate('parts_of_a_whole_at_most_six'), 'use' => 'lavkooPanels.ring(host, { parts, whole })'])
        <div data-k-draws="ring"></div>
    @endcomponent
    @component('admin-views.kohl.partials._specimen', ['name' => 'linked(host)', 'says' => translate('two_parts_as_the_two_rings_of_the_name'), 'use' => 'lavkooPanels.linked(host, [one, other])'])
        <div data-k-draws="linked"></div>
    @endcomponent
    @component('admin-views.kohl.partials._specimen', ['name' => 'heat(host)', 'says' => translate('when_people_order_the_days_by_their_hours'), 'use' => 'lavkooPanels.heat(host, { orders, days })', 'wide' => true])
        <div data-k-draws="heat"></div>
    @endcomponent
    @component('admin-views.kohl.partials._specimen', ['name' => 'falls(host)', 'says' => translate('how_a_sum_came_to_be'), 'use' => 'lavkooPanels.falls(host, { parts, whole })'])
        <div data-k-draws="falls"></div>
    @endcomponent
    @component('admin-views.kohl.partials._specimen', ['name' => 'goal(host)', 'says' => translate('how_far_a_goal_is_reached'), 'use' => 'lavkooPanels.goal(host)(.64, { daysInAll: 31, dayNow: 20 })'])
        <div data-k-draws="goal"></div>
        <input type="range" class="k-turner" min="0" max="100" value="64" data-k-turns-goal aria-label="{{ translate('how_far_a_goal_is_reached') }}">
    @endcomponent
    @component('admin-views.kohl.partials._specimen', ['name' => 'shelf(host)', 'says' => translate('the_stock_in_bottles'), 'use' => 'lavkooPanels.shelf(host, { groups, each })', 'wide' => true])
        <div data-k-draws="shelf"></div>
    @endcomponent
    @component('admin-views.kohl.partials._specimen', ['name' => 'spark(host)', 'says' => translate('the_small_line_inside_a_figure'), 'use' => '&lt;span data-k-spark="[3,5,4,8]" data-k-kind="line">&lt;/span>'])
        <div class="k-specimen__sparks">
            <span data-k-spark="[4,6,5,9,8,12,11,15,13,18]" data-k-kind="line" data-k-colour="--p-em"></span>
            <span data-k-spark="[4,6,5,9,8,12,11,15,13,18]" data-k-kind="bars" data-k-colour="--p-em"></span>
        </div>
    @endcomponent
    @component('admin-views.kohl.partials._specimen', ['name' => 'table(host)', 'says' => translate('the_same_figures_for_whoever_would_rather_read'), 'use' => 'lavkooPanels.table(host, { caption, heads, rows })'])
        <div data-k-draws="table" class="k-desk__table"></div>
    @endcomponent
</div>
