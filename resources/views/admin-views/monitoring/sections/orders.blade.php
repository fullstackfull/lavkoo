{{--
    The road of the orders: every state is a stop on the way from the customer to the door, and the heap on it is how many orders stand
    there. Below the road the orders left it: called off, brought back, failed. Under it, where an order contradicts itself.
--}}
@php
    use App\Services\Monitoring\InWords;

    $volume = $panel['volume'];
    $summary = $panel['summary'];
    $heaps = collect($volume['rows'] ?? [])->pluck('orders', 'status');
    $road = ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered'];
    $aside = $heaps->except($road);
    $tallest = max(1, (int) $heaps->max());
    $height = fn (int $orders): string => $orders === 0 ? '0' : round(max(3, $orders / $tallest * 100), 1);
    $stamp = fn (?string $at): string => $at === null ? '—' : dateForItsReaders(date: $at, format: 'j M, H:i');
    $disagreements = collect($panel['findings'])->map(fn (array $finding) => [
        'key' => $finding['key'], 'count' => $finding['count'], 'exact' => $finding['count_exact'], 'state' => $finding['state'] === 'no_data' ? 'ok' : $finding['state'],
        'loud' => $finding['severity'] === 'minor' ? 'info' : $finding['severity'],
        'note' => implode(' ', array_filter([$finding['note'], $finding['meaning'], $finding['action'], $finding['caveat']])) ?: null, 'remedy' => $finding['remedy'], 'source' => implode(', ', array_filter([$finding['source'], $finding['index']])),
        'said' => null, 'truncated' => $finding['truncated'],
        'money' => collect($finding['money'] ?? [])->map(fn (array $sum) => amountWithCode(amount: $sum['amount'], currencyCode: $sum['currency']))->all(),
        'columns' => [translate('order'), translate('it_stands_at'), translate('payment'), translate('amount'), translate('placed'), translate('last_touched')],
        'rows' => collect($finding['rows'])->map(fn (array $row) => [
            ['text' => '#' . $row['id'], 'href' => route('admin.orders.details', ['id' => $row['id']])],
            $row['order_status_known'] ? translate($row['order_status']) : ($row['order_status'] ?? '—'), $row['payment_status_known'] ? translate($row['payment_status']) : ($row['payment_status'] ?? '—'),
            ['text' => $row['amount'] === null ? '—' : amountWithCode(amount: $row['amount'], currencyCode: $row['currency']), 'small' => $row['currency'] === null && $row['amount'] !== null ? translate('without_a_currency') : null], $stamp($row['created_at']), ['text' => $stamp($row['updated_at']), 'more' => $row['detail']],
        ])->all(),
    ]);
    // Every comparison lists its own orders and stops at its limit: together they are at least as many as the longest of them.
    $contradicting = max((int) $summary['orders_implicated'], (int) collect($panel['findings'])->max('count'));
    // The orders of less than a week are never looked at alone, so the road says the time it really covers.
    $covered = $panel['scope']['floor_applied'] ? InWords::inTheLast(minutes: $panel['scope']['floor_days'] * 1440) : InWords::lately(range: $range);
@endphp
<x-k.area name="machine-watch" script />

<section class="k-path k-pane k-night k-stage" aria-labelledby="k-path-title">
    <header>
        <h2 id="k-path-title">{{ match (true) { $summary['checks_ran'] === 0 => translate('the_orders_could_not_be_compared'), $contradicting === 0 => translate('no_order_contradicts_itself'), default => strtr(translate($summary['orders_implicated_exact'] ? 'orders_that_contradict_themselves_:count' : 'orders_that_contradict_themselves_:count_or_more'), [':count' => InWords::figure(value: $contradicting)]) } }}</h2>
        <p>{{ $volume['state'] === 'ok' ? strtr(translate(':orders_were_placed_:lately'), [':orders' => InWords::counted(of: 'order', count: $volume['total']), ':lately' => lcfirst($covered)]) . ($panel['scope']['floor_applied'] ? ' ' . translate('less_than_that_is_never_looked_at_here') : '') : translate('the_orders_could_not_be_counted') }}</p>
    </header>
    @if ($volume['state'] === 'ok' && $heaps->isNotEmpty())
        <ol class="k-path__stops">
            @foreach ($road as $stop)
                <li style="--k-heap: {{ $height((int) $heaps->get($stop, 0)) }}%"><i aria-hidden="true"></i><b class="k-num">{{ InWords::figure(value: (int) $heaps->get($stop, 0)) }}</b><span>{{ translate($stop) }}</span></li>
            @endforeach
        </ol>
        @if ($aside->isNotEmpty())
            <ul class="k-path__aside" aria-label="{{ translate('left_the_road') }}">
                @foreach ($aside as $status => $orders)<li data-status="{{ $status }}"><span>{{ translate((string) $status) }}</span> <b class="k-num">{{ InWords::figure(value: $orders) }}</b></li>@endforeach
            </ul>
        @endif
    @else
        <x-mon.missing :state="$volume['state']" :title="translate($volume['state'] === 'failed' ? 'the_orders_could_not_be_counted' : 'nobody_ordered_in_this_time')" :note="$volume['note']" :remedy="$volume['remedy'] ?? null" />
    @endif
</section>

@if ($panel['shop']['state'] !== 'ok')
    <ul class="k-warns"><li data-loud="critical"><b>{{ translate('the_book_of_orders_does_not_answer') }}</b><x-mon.server-says :note="$panel['shop']['note']" :remedy="$panel['shop']['remedy']" /></li></ul>
@endif

@include('admin-views.monitoring.partials._disagreements')

<form method="get" action="{{ route('admin.monitoring.section', ['section' => 'orders']) }}" class="k-mr-sift">
    <input type="hidden" name="range" value="{{ $range }}">
    <label for="k-first">{{ translate('what_stands_first') }}</label>
    <select id="k-first" name="sort" class="k-select">
        <option value="amount" @selected($panel['sort'] === 'amount')>{{ translate('where_the_most_money_is') }}</option>
        <option value="count" @selected($panel['sort'] === 'count')>{{ translate('where_the_most_orders_are') }}</option>
    </select>
    <button class="k-btn k-btn--secondary">{{ translate('put_in_order') }}</button>
</form>

<div class="k-mr-folds">
    <x-mon.fold :title="translate('how_this_is_compared')">
        <ul class="k-mr-lead">
            <li>{{ strtr(translate('an_order_counts_as_stuck_after_:time'), [':time' => InWords::lasting(seconds: $panel['thresholds']['stuck_order_hours'] * 3600)]) }}</li>
            <li>{{ strtr(translate('of_the_newest_orders_:count_are_looked_at'), [':count' => InWords::figure(value: $panel['scope']['sample_limit'])]) }}</li>
            <li>{{ strtr(translate('stuck_orders_are_looked_for_over_:time'), [':time' => InWords::lasting(seconds: $panel['scope']['standing_days'] * 86400)]) }}</li>
            @if ($volume['other'] ?? 0)<li>{{ strtr(translate('orders_with_a_state_nobody_knows_:count'), [':count' => InWords::figure(value: $volume['other'])]) }}</li>@endif
        </ul>
        <x-mon.server-says :note="implode(' ', array_filter([$panel['scope']['note'], $panel['thresholds']['note'], $volume['amount_note'] ?? null, $summary['amount_note']]))" :source="implode(', ', array_filter([$volume['source'], $volume['index'], $panel['thresholds']['source']]))" />
    </x-mon.fold>
    <x-mon.fold :title="translate('what_is_measured_and_what_is_not')">
        <x-mon.readings :metrics="$panel['headline'] + $panel['gaps']['fields']" />
        <x-mon.server-says :note="$panel['gaps']['note']" :source="$panel['gaps']['source']" />
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
