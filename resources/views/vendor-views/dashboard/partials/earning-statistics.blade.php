{{-- What the shop earned, standing, and what the platform took of it, hanging below: one currency at a time, and no figure for a day that has not come. --}}
@php
    use Carbon\Carbon;

    $first = match ($dateType) {
        'MonthEarn' => now()->startOfMonth(),
        'WeekEarn' => now()->startOfWeek(Carbon::SUNDAY),
        default => now()->startOfYear(),
    };
    $isOfMonths = !in_array($dateType, ['MonthEarn', 'WeekEarn'], true);
    $times = collect($label)->keys()->map(static fn (int $index): Carbon => $isOfMonths ? $first->copy()->addMonths($index) : $first->copy()->addDays($index));
    $come = $times->filter(static fn (Carbon $time): bool => $time->lte(now()))->count();
    $upToNow = static fn (array $figures): array => array_map(static fn (int $index): mixed => $index < $come ? ($figures[$index] ?? 0) : null, $times->keys()->all());
    $drawn = [
        'words' => ['income' => translate('your_income'), 'commission' => translate('commission_of_the_platform'), 'when' => translate($isOfMonths ? 'month' : 'Day'), 'nothing' => translate('nothing_earned_in_this_period_yet')],
        'period' => translate(match ($dateType) { 'MonthEarn' => 'this_Month', 'WeekEarn' => 'this_Week', default => 'this_Year' }),
        'labels' => $times->map(static fn (Carbon $time): string => dateForItsReaders($time, match (true) { $isOfMonths => 'M', $dateType === 'WeekEarn' => 'D', default => 'j' }))->all(),
        'marks' => $times->map(static fn (Carbon $time): string => dateForItsReaders($time, match (true) { $isOfMonths => 'M', $dateType === 'WeekEarn' => 'D', default => 'j M' }))->all(),
        'long' => $times->map(static fn (Carbon $time): string => dateForItsReaders($time, $isOfMonths ? 'F Y' : 'l j F'))->all(),
        'each' => array_map(static fn (array $earning): array => [
            'text' => $earning['money']->written(amount: 0),
            'decimals' => $earning['money']->decimals(),
            'income' => $upToNow($earning['income']),
            'commission' => $upToNow($earning['commission']),
        ], $earnings),
    ];
@endphp
<section class="k-pane k-earned" data-k-earned="{{ json_encode($drawn, JSON_UNESCAPED_UNICODE) }}">
    <header class="k-pane__head">
        <h2 class="k-title">{{ translate('what_you_earned') }}</h2>
        @if (count($earnings) > 1)
            <div class="k-segments k-earned__money" data-k-segments role="group" aria-label="{{ translate('currency') }}">
                @foreach ($earnings as $earning)
                    <button type="button" value="{{ $loop->index }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $earning['money']->currencyCode() ?? $earning['money']->sign() }}</button>
                @endforeach
            </div>
        @endif
        <div class="k-segments earn-statistics-option" data-k-segments role="radiogroup" aria-label="{{ translate('period') }}">
            @foreach (['yearEarn' => translate('this_Year'), 'MonthEarn' => translate('this_Month'), 'WeekEarn' => translate('this_Week')] as $type => $name)
                <label>
                    <input type="radio" name="statistics" class="visually-hidden" value="{{ $type }}" {{ $dateType == $type ? 'checked' : '' }}>
                    <span data-date-type="{{ $type }}" class="earn-statistics">{{ $name }}</span>
                </label>
            @endforeach
        </div>
        <button type="button" class="k-round k-earned__turn" aria-pressed="false" data-k-as-table aria-label="{{ translate('show_as_a_table') }}" data-k-tip="{{ translate('show_as_a_table') }}"><x-k.icon name="table" :size="17" /></button>
    </header>
    <div id="earning-apex-line-chart" class="k-earned__sky" role="group" aria-label="{{ translate('earning_statistics') }}"></div>
    <div class="k-earned__table" tabindex="0" hidden></div>
    <ul class="k-legend"><li><i class="k-key" style="--p-key: var(--p-sand)"></i>{{ translate('your_income') }}</li><li><i class="k-key" style="--p-key: var(--p-fall)"></i>{{ translate('commission_of_the_platform') }}</li></ul>
</section>
<span id="earn-statistics" data-action="{{ route('vendor.dashboard.earning-statistics') }}"></span>
