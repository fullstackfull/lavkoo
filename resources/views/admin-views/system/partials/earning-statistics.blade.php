<section class="k-panel">
    <header class="k-panel__head">
        <h2 class="k-panel__title">{{ translate('Earning_Statistics') }}</h2>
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
    <div id="earning-apex-line-chart" class="k-panel__chart"></div>
</section>
<span id="earn-statistics" data-action="{{ route('admin.dashboard.earning-statistics') }}"></span>
<span id="earn-statistics-data" data-inhouse-text = "{{ translate('inhouse') }}" data-vendor-text = "{{ translate('vendor') }}" data-commission-text = "{{ translate('commission') }}" data-inhouse-earn="{{json_encode($inHouseEarning)}}" data-vendor-earn="{{json_encode($vendorEarning)}}" data-commission-earn ={{json_encode($commissionEarn)}} data-label="{{json_encode($label)}}"></span>
<input name="earn_statistics_label_count" value="{{count($label)}}" hidden>
