<section class="k-panel">
    <header class="k-panel__head">
        <h2 class="k-panel__title">{{ translate('earning_statistics') }}</h2>
        <ul class="option-select-btn earn-statistics-option">
                <li>
                    <label>
                        <input type="radio" name="statistics" hidden value="yearEarn" {{ $dateType == 'yearEarn' ? 'checked' : '' }}>
                        <span data-date-type="yearEarn" class="earn-statistics">{{ translate('this_Year') }}</span>
                    </label>
                </li>
                <li>
                    <label>
                        <input type="radio" name="statistics" hidden value="MonthEarn" {{ $dateType == 'MonthEarn' ? 'checked' : '' }}>
                        <span data-date-type="MonthEarn" class="earn-statistics">{{ translate('this_Month') }}</span>
                    </label>
                </li>
                <li>
                    <label>
                        <input type="radio" name="statistics" hidden value="WeekEarn" {{ $dateType == 'WeekEarn' ? 'checked' : '' }}>
                        <span data-date-type="WeekEarn" class="earn-statistics">{{ translate('this_Week') }}</span>
                    </label>
                </li>
        </ul>
    </header>
    @foreach ($earnings as $earning)
        @if (count($earnings) > 1)
            <h3 class="k-panel__title mt-3">{{ $earning['money']->currencyCode() ?? $earning['money']->sign() }}</h3>
        @endif
        <div @if ($loop->first) id="earning-apex-line-chart" @endif class="k-panel__chart"></div>
        <span @if ($loop->first) id="earn-statistics-data" @endif class="earn-statistics-data" data-sign="{{ $earning['money']->sign() }}" data-decimals="{{ $earning['money']->decimals() }}" data-vendor-text="{{ translate('income') }}" data-commission-text="{{ translate('commission_given') }}" data-vendor-earn="{{ json_encode($earning['income']) }}" data-commission-earn="{{ json_encode($earning['commission']) }}" data-label="{{ json_encode($label) }}"></span>
    @endforeach
</section>
<span id="earn-statistics" data-action="{{ route('vendor.dashboard.earning-statistics') }}"></span>
<input name="earn_statistics_label_count" value="{{count($label)}}" hidden>
