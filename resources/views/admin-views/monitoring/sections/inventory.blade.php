{{--
    The book of the stock against the shelf, on a pair of scales: the pans hang level while both say the same, and tip as soon as products
    disagree. Beside it what moved, coming in and going out. Below, where book and shelf do not agree.
--}}
@php
    use App\Services\Monitoring\InWords;

    $catalogue = $panel['catalogue'];
    $ledger = $panel['ledger'];
    $summary = $panel['summary'];
    // Every comparison lists its own products and stops at its limit: together they are at least as many as the longest of them.
    $wrong = $summary['checks_ran'] === 0 ? null : max((int) $summary['products_implicated'], (int) collect($panel['findings'])->max('count'));
    $moves = collect($ledger['by_type'] ?? []);
    $most = max(1, (int) $moves->max('movements'));
    $kindOf = fn (array $move): string => $move['known'] ? translate('stock_moved_' . $move['type']) : ($move['type'] ?: translate('it_was_not_reported'));
    $amountOf = fn (?int $count): string => $count === null ? '—' : InWords::figure(value: $count);
    $disagreements = collect($panel['findings'])->map(fn (array $finding) => [
        'key' => $finding['key'], 'count' => $finding['count'], 'exact' => $finding['count_exact'], 'state' => $finding['state'] === 'no_data' ? 'ok' : $finding['state'],
        'loud' => $finding['severity'] === 'minor' ? 'info' : $finding['severity'],
        'note' => implode(' ', array_filter([$finding['note'], $finding['meaning'], $finding['action'], $finding['caveat']])) ?: null, 'remedy' => $finding['remedy'], 'source' => implode(', ', array_filter([$finding['source'], $finding['index']])),
        'said' => $finding['units'] ? strtr(translate('pieces_concerned_:count'), [':count' => InWords::figure(value: $finding['units'])]) : null, 'truncated' => $finding['truncated'],
        'columns' => [translate('product'), translate('the_product_says'), translate('the_other_book_says'), translate('pieces_concerned'), translate('at_what_time')],
        'rows' => collect($finding['rows'])->map(fn (array $row) => [
            ['text' => $row['product'] ?? '—', 'small' => $row['product_id'] ? '#' . $row['product_id'] : null], $amountOf($row['stock']), $amountOf($row['counted']), $amountOf($row['units']),
            ['text' => $row['at'] === null ? translate('it_stands_so_now') : dateForItsReaders(date: $row['at'], format: 'j M, H:i'), 'more' => $row['detail']],
        ])->all(),
    ]);
@endphp
<x-k.area name="machine-watch" script />

<section class="k-scales" aria-labelledby="k-scales-title">
    <div class="k-scales__beam" data-tipped="{{ $wrong === null ? 'unknown' : ($wrong > 0 ? 'yes' : 'no') }}" aria-hidden="true">
        <svg viewBox="0 0 320 210" focusable="false">
            <path class="k-scales__post" d="M160 34v150M118 188h84" />
            <g class="k-scales__arm"><path d="M46 44h228" /><circle cx="160" cy="44" r="7" />
                <g class="k-scales__pan"><path d="M46 44 18 112M46 44l28 68" /><path class="k-scales__dish" d="M12 112h68a34 22 0 0 1-68 0z" /></g>
                <g class="k-scales__pan"><path d="M274 44l-28 68M274 44l28 68" /><path class="k-scales__dish" d="M240 112h68a34 22 0 0 1-68 0z" /></g>
            </g>
        </svg>
        <span>{{ translate('the_book') }}</span><span>{{ translate('the_shelf') }}</span>
    </div>
    <div>
        <h2 id="k-scales-title">{{ match (true) { $wrong === null => translate('book_and_shelf_could_not_be_compared'), $wrong === 0 => translate('book_and_shelf_say_the_same'), default => strtr(translate($summary['products_implicated_exact'] ? 'products_whose_stock_does_not_add_up_:count' : 'products_whose_stock_does_not_add_up_:count_or_more'), [':count' => InWords::figure(value: $wrong)]) } }}</h2>
        @if ($catalogue['state'] === 'ok')
            <dl class="k-alarm__facts k-scales__three">
                <div><dt>{{ translate('offered_for_sale') }}</dt><dd class="k-num">{{ $amountOf($catalogue['sellable']) }}</dd></div>
                <div><dt>{{ translate('with_nothing_left') }}</dt><dd class="k-num">{{ $amountOf($catalogue['zero']) }}</dd></div>
                <div><dt>{{ translate('sold_below_nothing') }}</dt><dd class="k-num">{{ $amountOf($catalogue['negative']) }}</dd></div>
            </dl>
        @else
            <x-mon.missing :state="$catalogue['state']" :title="translate('the_products_could_not_be_counted')" :note="$catalogue['note']" :remedy="$catalogue['remedy']" />
        @endif
        @if ($moves->isNotEmpty())
            <h3 class="k-title">{{ strtr(translate('the_last_:count_movements'), [':count' => InWords::figure(value: $ledger['examined'])]) }}</h3>
            <ul class="k-moves">
                @foreach ($moves as $move)
                    <li style="--k-filled: {{ round($move['movements'] / $most * 100, 1) }}%"><span>{{ $kindOf($move) }}</span><i aria-hidden="true"></i><b class="k-num">{{ InWords::figure(value: $move['movements']) }}</b></li>
                @endforeach
            </ul>
            <p class="k-mr-lead">{{ strtr(translate('from_:start_to_:end'), [':start' => dateForItsReaders(date: $ledger['oldest_at'], format: 'j M, H:i'), ':end' => dateForItsReaders(date: $ledger['newest_at'], format: 'j M, H:i')]) }}</p>
        @else
            <x-mon.missing :state="$ledger['state']" :title="translate('no_movement_of_stock_is_written_down')" :note="$ledger['note']" :remedy="$ledger['remedy']" />
        @endif
    </div>
</section>

@if ($panel['shop']['state'] !== 'ok')
    <ul class="k-warns"><li data-loud="critical"><b>{{ translate('the_book_of_the_stock_does_not_answer') }}</b><x-mon.server-says :note="$panel['shop']['note']" :remedy="$panel['shop']['remedy']" /></li></ul>
@endif

@include('admin-views.monitoring.partials._disagreements')

<form method="get" action="{{ route('admin.monitoring.section', ['section' => 'inventory']) }}" class="k-mr-sift">
    <input type="hidden" name="range" value="{{ $range }}">
    <label for="k-first">{{ translate('what_stands_first') }}</label>
    <select id="k-first" name="sort" class="k-select">
        <option value="units" @selected($panel['sort'] === 'units')>{{ translate('where_the_most_pieces_are') }}</option>
        <option value="count" @selected($panel['sort'] === 'count')>{{ translate('where_the_most_products_are') }}</option>
    </select>
    <button class="k-btn k-btn--secondary">{{ translate('put_in_order') }}</button>
</form>

<div class="k-mr-folds">
    <x-mon.fold :title="translate('how_this_is_compared')">
        <ul class="k-mr-lead">
            <li>{{ translate('stock_is_compared_as_it_stands_now_the_time_chosen_above_changes_nothing') }}</li>
            <li>{{ strtr(translate('of_the_newest_movements_:count_are_looked_at'), [':count' => InWords::figure(value: $panel['scope']['movement_sample_limit'])]) }}</li>
            <li>{{ strtr(translate('of_the_products_:count_are_looked_at_for_every_comparison'), [':count' => InWords::figure(value: $panel['scope']['stock_sample_limit'])]) }}</li>
        </ul>
        <x-mon.server-says :note="implode(' ', array_filter([$panel['scope']['note'], $catalogue['sellable_definition'], $catalogue['total_note'], $ledger['writers'], $summary['note']]))" :source="implode(', ', array_filter([$catalogue['source'], $ledger['source']]))" />
    </x-mon.fold>
    <x-mon.fold :title="translate('what_is_measured_and_what_is_not')">
        <x-mon.readings :metrics="$panel['headline'] + $panel['gaps']['fields']" />
        <x-mon.server-says :note="$panel['gaps']['note']" :source="$panel['gaps']['source']" />
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
