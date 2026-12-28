{{-- The first and the last day of a deal, with the length between them. Pass $deal, null for a new one. --}}
<x-k.part :title="translate('from_when_to_when')" :lead="translate('it_begins_with_the_first_minute_of_the_first_day_and_ends_with_the_last_minute_of_the_last')">
    <div class="k-part__fields k-span" data-k-span>
        <div class="k-field form-group">
            <label for="start-date-time" class="k-field__label">{{ translate('Start_Date') }}<span class="k-field__required" aria-hidden="true">*</span></label>
            <span class="k-day"><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="start_date" id="start-date-time" class="form-control" data-required-msg="{{ translate('start_date_field_is_required') }}" required value="{{ $deal ? date('Y-m-d', strtotime($deal['start_date'])) : '' }}"></span>
        </div>
        <p class="k-span__long" aria-live="polite"><span>{{ translate('days') }}</span><b class="k-num" data-k-days-long>–</b></p>
        <div class="k-field form-group">
            <label for="end-date-time" class="k-field__label">{{ translate('End_Date') }}<span class="k-field__required" aria-hidden="true">*</span></label>
            <span class="k-day"><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="end_date" id="end-date-time" class="form-control" data-required-msg="{{ translate('end_date_field_is_required') }}" required value="{{ $deal ? date('Y-m-d', strtotime($deal['end_date'])) : '' }}"></span>
        </div>
    </div>
</x-k.part>
