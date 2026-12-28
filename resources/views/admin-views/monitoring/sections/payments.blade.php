{{--
    The road of the money: tried, answered, booked. Every way of paying is a lane; the part that was taken is full, what was refused is rose
    at its end. A place nobody writes down stands empty and says so. Below, where the money's own books do not agree.
--}}
@php
    use App\Services\Monitoring\InWords;

    $volume = $panel['volume'];
    $recording = $panel['recording'];
    $rate = $panel['rate'];
    $gateways = $panel['gateways'];
    $declines = $panel['declines'];
    $scans = $panel['scans'];
    $totals = $volume['totals'] ?? null;
    $lanes = collect($volume['rows'] ?? [])->sortByDesc('settled')->values();
    $longest = max(1, (int) $lanes->max('settled'));
    $isACode = fn (?string $currency): bool => preg_match('/^[A-Z]{3}$/', (string) $currency) === 1;
    $moneyOf = fn (?array $sums): string => collect($sums)->map(fn (array $sum) => $isACode($sum['currency']) ? amountWithCode(amount: $sum['amount'], currencyCode: $sum['currency']) : strtr(translate(':amount_without_a_currency'), [':amount' => amountWithoutCode(amount: $sum['amount'])]))->implode(translate('list_comma'));
    $wayOf = fn (?string $way): string => $way === null ? translate('it_was_not_reported') : translateIfKnown($way);
    $kinds = ['gateway' => 'through_a_payment_house', 'offline' => 'by_cash_wallet_or_transfer', 'unknown' => 'not_set_up_here_as_a_payment_house'];
    $stamp = fn (?string $at): string => $at === null ? '—' : dateForItsReaders(date: $at, format: 'j M, H:i');
    $disagreements = collect($panel['findings'])->map(fn (array $finding, string $key) => [
        'key' => $key, 'count' => $finding['count'], 'exact' => $finding['count_exact'], 'state' => $finding['state'] === 'no_data' ? 'ok' : $finding['state'], 'loud' => 'major', 'said' => null,
        'note' => implode(' ', array_filter([$finding['note'], $finding['means'], $finding['action']])) ?: null, 'remedy' => $finding['remedy'], 'source' => $finding['source'], 'truncated' => $finding['truncated'],
        'columns' => [translate('reference'), translate('way_of_paying'), translate('amount'), translate('the_other_book_says'), translate('at_what_time')],
        'rows' => collect($finding['rows'])->map(fn (array $row) => [
            $row['kind'] === 'order' ? ['text' => '#' . $row['reference'], 'href' => route('admin.orders.details', ['id' => $row['reference']])] : ['text' => $row['reference'] ?? '—', 'small' => translate('kind_of_line_' . $row['kind'])],
            $wayOf($row['gateway']), $row['amount'] === null ? '—' : amountWithCode(amount: $row['amount'], currencyCode: $row['currency']), $row['expected'] === null ? '—' : amountWithCode(amount: $row['expected'], currencyCode: $row['currency']), ['text' => $stamp($row['occurred_at']), 'more' => $row['detail']],
        ])->all(),
    ])->sortByDesc('count')->values();
    $chartOf = fn (string $of): array => ['points' => collect($panel['timeline']['points'] ?? [])->map(fn (array $point) => ['t' => $point['t'], 'v' => $point[$of]])->all(), 'unit' => null] + $panel['timeline'];
    $unbooked = $panel['findings']['paid_without_settlement'] ?? null;
    $unbookedCount = $unbooked !== null && in_array($unbooked['state'], ['ok', 'no_data'], true) ? (int) $unbooked['count'] : null;
@endphp
<x-k.area name="machine-watch" script />

<section class="k-toll k-pane k-night k-stage" aria-labelledby="k-toll-title">
    <header>
        <h2 id="k-toll-title">{{ $totals === null || $volume['state'] === 'failed' ? translate('the_payments_could_not_be_read') : ($totals['settled'] === 0 ? translate('nobody_paid_in_this_time') : strtr(translate('payments_taken_:count'), [':count' => InWords::figure(value: $totals['succeeded'])])) }}</h2>
        <p>{{ InWords::lately(range: $range) }}@if ($totals && $totals['captured']): {{ $moneyOf($totals['captured']) }}@endif</p>
    </header>
    @if ($totals !== null && $volume['state'] !== 'failed')
        <ol class="k-toll__gates">
            <li data-went="{{ $recording['starts_recorded'] && $totals['started'] > 0 ? 'yes' : 'no' }}"><b class="k-num">{{ $recording['starts_recorded'] ? InWords::figure(value: $totals['started']) : '—' }}</b><strong>{{ translate('tried') }}</strong><small>{{ translate($recording['starts_recorded'] ? 'went_to_a_payment_house' : 'nobody_writes_down_who_set_out') }}</small></li>
            <li data-went="{{ $totals['settled'] > 0 ? 'yes' : 'no' }}" data-refused="{{ $totals['failed'] > 0 ? 'yes' : 'no' }}"><b class="k-num">{{ InWords::figure(value: $totals['settled']) }}</b><strong>{{ translate('the_payment_house_answered') }}</strong><small>{{ strtr(translate('refused_:count'), [':count' => InWords::figure(value: $totals['failed'])]) }}</small></li>
            <li data-went="{{ $totals['settled'] > 0 ? 'yes' : 'no' }}"><b class="k-num">{{ $unbookedCount === null ? '—' : InWords::figure(value: $unbookedCount) }}</b><strong>{{ translate('paid_and_not_booked') }}</strong><small>{{ $unbookedCount === null ? translate('the_books_could_not_be_compared') : strtr(translate('orders_looked_at_:count'), [':count' => InWords::figure(value: $panel['scope']['orders_examined'])]) }}</small></li>
        </ol>
        @if ($lanes->isNotEmpty())
            <ul class="k-toll__lanes">
                @foreach ($lanes as $lane)
                    <li>
                        <span><b>{{ $wayOf($lane['gateway']) }}</b><small>{{ translate($kinds[$lane['kind']] ?? 'it_was_not_reported') }}</small></span>
                        <i style="--k-taken: {{ round($lane['succeeded'] / $longest * 100, 1) }}%; --k-refused: {{ round($lane['failed'] / $longest * 100, 1) }}%" aria-hidden="true"></i>
                        <span class="k-toll__said"><b class="k-num">{{ InWords::figure(value: $lane['succeeded']) }}</b>@if ($lane['failed'])<em>{{ strtr(translate('refused_:count'), [':count' => InWords::figure(value: $lane['failed'])]) }}</em>@endif <small>{{ $lane['captured'] ? $moneyOf($lane['captured']) : ($lane['started'] ? strtr(translate('set_out_:count'), [':count' => InWords::figure(value: $lane['started'])]) : '') }}</small></span>
                    </li>
                @endforeach
            </ul>
        @endif
    @else
        <x-mon.server-says :note="$volume['note']" :remedy="$volume['remedy'] ?? null" />
    @endif
</section>

<ul class="k-warns">
    @foreach ($gateways['test_active'] ?? [] as $testing)
        <li data-loud="warning"><b>{{ strtr(translate(':way_is_switched_on_for_trying_out'), [':way' => $wayOf($testing)]) }}</b><span>{{ translate('orders_paid_this_way_look_paid_and_no_money_moves') }}</span></li>
    @endforeach
    @if ($recording['can_compute_rate'] !== true)
        <li data-loud="{{ $recording['state'] === 'failed' ? 'warning' : 'info' }}"><b>{{ translate('how_many_of_a_hundred_succeed_cannot_be_said_for_this_time') }}</b><span>{{ $recording['first_failure_at'] ? strtr(translate('refusals_are_written_down_since_:date'), [':date' => $stamp($recording['first_failure_at'])]) : translate('no_refusal_was_ever_written_down') }}</span><x-mon.server-says :note="$recording['note']" :remedy="$recording['remedy']" :source="$recording['failure_hook']" /></li>
    @endif
</ul>

@include('admin-views.monitoring.partials._disagreements')

<div class="k-mr-folds">
    <x-mon.fold :title="translate('how_many_of_a_hundred_succeed')" :said="$rate['rate'] === null ? null : InWords::share(percent: $rate['rate'])">
        @if ($rate['state'] === 'ok')
            <x-mon.table :columns="[translate('payment_house'), translate('money_taken'), translate('not_through'), translate('of_a_hundred')]" :rows="collect($rate['rows'])->map(fn (array $row) => [$wayOf($row['gateway']), InWords::figure(value: $row['succeeded']), ['text' => InWords::figure(value: $row['failed']), 'tone' => $row['failed'] > 0 ? 'bad' : null], $row['success_rate'] === null ? translate('nobody_paid_this_way') : ['text' => InWords::share(percent: $row['success_rate']), 'share' => $row['success_rate']]])->all()" />
        @else
            <x-mon.missing :state="$rate['state']" :title="translate('how_many_of_a_hundred_succeed_cannot_be_said_for_this_time')" :note="$rate['note']" :remedy="$rate['remedy']" />
        @endif
        <p class="k-mr-lead">{{ strtr(translate('left_out_because_they_cannot_be_refused_:count'), [':count' => InWords::figure(value: $rate['excluded_offline'] ?? 0)]) }}@if ($rate['excluded_unclassified'] ?? 0) {{ strtr(translate('left_out_because_the_way_is_not_set_up_here_:count'), [':count' => InWords::figure(value: $rate['excluded_unclassified'])]) }}@endif</p>
        <x-mon.server-says :note="$rate['basis'] . ' ' . $rate['caveat']" :source="$rate['source']" />
    </x-mon.fold>
    <x-mon.fold :title="translate('payments_over_time')">
        <div class="k-tides">
            <x-mon.tide :range="$range" :chart="$chartOf('hits')" :name="translate('money_taken')" />
            <x-mon.tide :range="$range" :chart="$chartOf('errors')" :name="translate('not_through')" />
        </div>
        <p class="k-mr-lead">{{ $recording['first_failure_at'] ? strtr(translate('refusals_are_written_down_since_:date'), [':date' => $stamp($recording['first_failure_at'])]) : translate('no_refusal_was_ever_written_down') }}</p>
    </x-mon.fold>
    <x-mon.fold :title="translate('the_payment_houses')" :said="$gateways['state'] === 'ok' ? count($gateways['rows']) : null">
        @if ($gateways['state'] === 'ok' && !empty($gateways['rows']))
            <x-mon.table :columns="[translate('payment_house'), translate('switched_on'), translate('for_real_or_for_trying'), translate('money_taken'), translate('not_through')]" :rows="collect($gateways['rows'])->map(fn (array $row) => [
                $wayOf($row['gateway']), translate($row['active'] ? 'yes' : 'no'),
                ['text' => match (true) { $row['mode'] === null => translate('it_was_not_reported'), $row['mode_known'] => translate($row['mode'] === 'test' ? 'for_trying_out' : 'for_real'), default => $row['mode'] }, 'tone' => $row['mode'] === 'test' && $row['active'] ? 'warn' : null], InWords::figure(value: $row['succeeded']) ?? '—', InWords::figure(value: $row['failed']) ?? '—',
            ])->all()" />
            <p class="k-mr-lead">{{ strtr(translate('switched_on_for_real_:count'), [':count' => InWords::figure(value: $gateways['live_count'])]) }}</p>
            @if ($gateways['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$gateways['state']" :title="translate('no_payment_house_is_set_up')" :note="$gateways['note']" :remedy="$gateways['remedy']" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('what_was_refused_and_how_much')">
        @if ($lanes->where('failed', '>', 0)->isNotEmpty())
            <x-mon.table :columns="[translate('way_of_paying'), translate('not_through'), translate('money_in_them')]" :rows="$lanes->where('failed', '>', 0)->map(fn (array $lane) => [$wayOf($lane['gateway']), InWords::figure(value: $lane['failed']), $moneyOf($lane['declined_value']) ?: '—'])->values()->all()" />
        @else
            <p class="k-calm">{{ translate('no_payment_was_refused_in_this_time') }}</p>
        @endif
        @if ($volume['truncated'] ?? false)<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        <h3 class="k-title">{{ translate('what_paytabs_itself_answered') }}</h3>
        @if ($declines['state'] === 'ok')
            <dl class="k-alarm__facts">
                <div><dt>{{ translate('said_yes') }}</dt><dd class="k-num">{{ InWords::figure(value: $declines['approved']) }}</dd></div>
                <div><dt>{{ translate('said_no') }}</dt><dd class="k-num">{{ InWords::figure(value: $declines['declined']) }}</dd></div>
                <div><dt>{{ translate('no_of_a_hundred') }}</dt><dd class="k-num">{{ InWords::share(percent: $declines['decline_rate']) ?? '—' }}</dd></div>
            </dl>
            @if (!empty($declines['codes']))<x-mon.table :columns="[translate('the_number_it_gave_as_a_reason'), translate('how_many_times_so_far')]" :rows="collect($declines['codes'])->map(fn (array $code) => [(string) $code['code'], InWords::figure(value: $code['attempts'])])->all()" />@endif
            @if ($declines['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
            <x-mon.server-says :source="$declines['source']" />
        @else
            <x-mon.missing :state="$declines['state']" :title="translate($declines['state'] === 'failed' ? 'what_paytabs_answered_could_not_be_read' : 'paytabs_answered_nothing_in_this_time')" :note="$declines['note']" :remedy="$declines['remedy']" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('how_this_is_compared')">
        <p class="k-mr-lead">{{ strtr(translate('of_the_newest_orders_:count_are_looked_at'), [':count' => InWords::figure(value: $panel['scope']['limit'])]) }}@if ($panel['scope']['oldest_order_at']) {{ strtr(translate('from_:start_to_:end'), [':start' => $stamp($panel['scope']['oldest_order_at']), ':end' => $stamp($panel['scope']['newest_order_at'])]) }}@endif</p>
        @if ($scans['state'] === 'ok')
            <x-mon.table :columns="[translate('book'), translate('was_it_read'), translate('lines_about')]" :rows="collect($scans['rows'])->map(fn (array $row) => [$row['table'], ['text' => translate($row['state'] === 'ok' ? 'yes' : 'no'), 'tone' => $row['state'] === 'ok' ? null : 'warn'], ['text' => InWords::figure(value: $row['estimated_rows']) ?? '—', 'more' => trim(($row['note'] ?? '') . ' ' . ($row['remedy'] ?? '')) ?: null, 'how' => \App\Services\Monitoring\RemedyInWords::of(remedy: $row['remedy'] ?? null)]])->all()" />
            <p class="k-mr-lead">{{ strtr(translate('a_book_of_more_than_:count_lines_is_not_opened_so_the_shop_stays_fast'), [':count' => InWords::figure(value: $scans['ceiling'])]) }}</p>
        @else
            <x-mon.missing :state="$scans['state']" :title="translate('the_size_of_the_books_could_not_be_read')" :note="$scans['note']" />
        @endif
        <x-mon.server-says :note="$panel['scope']['note']" :remedy="$panel['scope']['remedy']" :source="implode(', ', array_filter([$panel['scope']['source'], $panel['scope']['index'], $scans['source'] ?? null]))" />
    </x-mon.fold>
    <x-mon.fold :title="translate('what_is_measured_and_what_is_not')">
        <x-mon.readings :metrics="$panel['headline'] + $panel['unrecorded']['fields']" />
        <x-mon.server-says :note="$panel['unrecorded']['note']" />
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
