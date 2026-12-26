<section class="k-panel">
    <header class="k-panel__head">
        <h2 class="k-panel__title">{{ translate('Order_Statistics') }}</h2>
        <ul class="option-select-btn order-statistics-option">
                <li>
                    <label>
                        <input type="radio" name="statistics4" hidden value="yearEarn" {{ $dateType == 'yearEarn' ? 'checked' : '' }}>
                        <span data-date-type="yearEarn" class="order-statistics">{{ translate('this_Year') }}</span>
                    </label>
                </li>
                <li>
                    <label>
                        <input type="radio" name="statistics4" hidden value="MonthEarn" {{ $dateType == 'MonthEarn' ? 'checked' : '' }}>
                        <span data-date-type="MonthEarn" class="order-statistics">{{ translate('this_Month') }}</span>
                    </label>
                </li>
                <li>
                    <label>
                        <input type="radio" name="statistics4" hidden value="WeekEarn" {{ $dateType == 'WeekEarn' ? 'checked' : '' }}>
                        <span data-date-type="WeekEarn" class="order-statistics">{{ translate('this_Week') }}</span>
                    </label>
                </li>
        </ul>
    </header>
    <div id="apex-line-chart" class="k-panel__chart"></div>
</section>
<span id="order-statistics" data-action="{{route('admin.dashboard.order-statistics') }}"></span>
<span id="order-statistics-data" data-inhouse-text = "{{ translate('inhouse') }}" data-vendor-text = "{{ translate('vendor') }}" data-inhouse-order-earn="{{json_encode($inHouseOrderEarningArray)}}" data-vendor-order-earn="{{json_encode($vendorOrderEarningArray)}}" data-label="{{json_encode($label)}}"></span>
<input name="order_statistics_label_count" value="{{count($label)}}" hidden>
