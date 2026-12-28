{{-- The period of a report: every choice is one press; between two days asks for the days. The list keeps the answer, and the form it stands in sends it. --}}
@props(['date_type', 'from' => null, 'to' => null, 'alwaysSends' => false])
@php($periods = ['today' => 'today', 'this_week' => 'this_Week', 'this_month' => 'this_Month', 'this_year' => 'this_Year', 'custom_date' => 'custom_Date'])
<div class="k-when" data-k-when-asked>
    <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('select_Date') }}">
        @foreach ($periods as $period => $words)
            <button type="button" data-k-period="{{ $period }}" aria-pressed="{{ $date_type == $period ? 'true' : 'false' }}">{{ translate($words) }}</button>
        @endforeach
    </div>
    <select class="visually-hidden" name="date_type" id="date_type" tabindex="-1" aria-hidden="true">
        @foreach ($periods as $period => $words)
            <option value="{{ $period }}" {{ $date_type == $period ? 'selected' : '' }}>{{ translate($words) }}</option>
        @endforeach
    </select>
    <div class="k-when__days" @if ($date_type != 'custom_date') hidden @endif>
        <label class="k-day" id="from_div"><span>{{ translate('from') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="from" value="{{ $from }}" id="from_date" aria-label="{{ translate('Start_Date') }}" @required($date_type == 'custom_date')></label>
        <label class="k-day" id="to_div"><span>{{ translate('to') }}</span><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" value="{{ $to }}" name="to" id="to_date" aria-label="{{ translate('End_Date') }}" @required($date_type == 'custom_date')></label>
        <button type="submit" class="k-btn k-btn--primary filter-btn">{{ translate('filter') }}</button>
    </div>
</div>
