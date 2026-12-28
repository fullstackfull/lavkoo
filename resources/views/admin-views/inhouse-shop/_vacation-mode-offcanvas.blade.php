@use('Carbon\Carbon')
@php
    $vacationStartDate = isset($vacation['vacation_start_date']) ? Carbon::parse($vacation['vacation_start_date']) : now();
    $vacationEndDate = isset($vacation['vacation_end_date']) ? Carbon::parse($vacation['vacation_end_date']) : now();
@endphp
{{-- The holiday of the shop: whether, from when to when, and the note its door carries meanwhile. --}}
<form action="{{ route('admin.business-settings.inhouse-shop-vacation-update') }}" method="post"
      id="vendor-vacation-offcanvas-form" data-k-bench data-k-holiday>
    @csrf
    <div class="offcanvas offcanvas-end k-holiday" tabindex="-1" id="offcanvasVacationMode"
        aria-labelledby="offcanvasVacationModeLabel">
        <div class="offcanvas-header">
            <h2 id="offcanvasVacationModeLabel">{{ translate('the_holiday_of_the_shop') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </div>
        <div class="offcanvas-body">
            <div class="k-holiday__door" aria-hidden="true">
                <p class="k-holiday__note"><b data-k-when="status">{{ translate('on_holiday') }}</b><b data-k-when="!status">{{ translate('open_for_customers') }}</b><span data-k-when="status" data-k-mirror="vacation_note" dir="auto"></span></p>
            </div>

            <x-k.line :label="translate('Vacation_Mode')" for="vacation_close" kind="switch" :hint="translate('customers_see_the_shop_and_cannot_order_from_it')">
                <label class="switcher" for="vacation_close">
                    <input type="checkbox" name="status" class="switcher_input" value="1"
                        id="vacation_close" {{ $vacation['status'] == 1 ? 'checked' : '' }}>
                    <span class="switcher_control"></span>
                </label>
            </x-k.line>

            <fieldset class="k-holiday__long">
                <legend>{{ translate('how_long') }}</legend>
                <div class="k-segments k-segments--fields" data-k-segments>
                    <label for="duration_type2"><input class="visually-hidden" type="radio"
                               name="vacation_duration_type" id="duration_type2" value="until_change"
                            {{ isset($vacation['vacation_duration_type']) && $vacation['vacation_duration_type'] == 'until_change' ? 'checked' : '' }}>{{ translate('until_you_end_it') }}</label>
                    <label for="duration_type1"><input class="visually-hidden" type="radio"
                            name="vacation_duration_type" id="duration_type1" value="one_day"
                            {{ isset($vacation['vacation_duration_type']) && $vacation['vacation_duration_type'] == 'one_day' ? 'checked' : '' }}>{{ translate('one_day') }}</label>
                    <label for="duration_type3"><input class="visually-hidden" type="radio"
                            name="vacation_duration_type" id="duration_type3" value="custom"
                            {{ !isset($vacation['vacation_duration_type']) || $vacation['vacation_duration_type'] == 'custom' ? 'checked' : '' }}>{{ translate('from_day_to_day') }}</label>
                </div>
            </fieldset>

            <div class="start-and-end-date custom-time-range-container k-holiday__days" data-k-when="!vacation_duration_type=until_change">
                <x-k.field class="vacation-time-required" :label="translate('Start_Date')" for="custom_time_range_start">
                    <span class="k-day"><b class="k-day__said">{{ translate('choose_a_day_and_an_hour') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" class="form-control" name="vacation_start_date"
                        id="custom_time_range_start" step="any"
                        value="{{ old('vacation_start_date', $vacationStartDate ?? '') }}" required></span>
                </x-k.field>
                <x-k.field class="vacation-time-required" :label="translate('End_Date')" for="custom_time_range_end">
                    <span class="k-day"><b class="k-day__said">{{ translate('choose_a_day_and_an_hour') }}</b><x-k.icon name="calendar" :size="16" /><input type="datetime-local" class="form-control" name="vacation_end_date"
                        id="custom_time_range_end" step="any"
                        value="{{ old('vacation_end_date', $vacationEndDate ?? '') }}" required></span>
                </x-k.field>
                <p id="dateError" class="k-field__error" role="alert" @style(['display: none' => true])>{{ translate('start_date_cannot_be_greater_than_end_date.') }}</p>
            </div>

            <x-k.field :label="translate('the_note_in_the_door')" for="vacation_note" :hint="translate('customers_read_it_on_the_page_of_the_shop_while_it_is_on_holiday')">
                <textarea class="form-control" name="vacation_note" id="vacation_note" rows="3" dir="auto">{{ $vacation['vacation_note'] }}</textarea>
            </x-k.field>
            <x-k.step-up id="shop-vacation" action="store_switch" />
        </div>
        <div class="offcanvas-footer k-holiday__foot">
            <x-k.button type="reset">{{ translate('reset') }}</x-k.button>
            <x-k.button type="submit" variant="primary">{{ translate('save_Changes') }}</x-k.button>
        </div>
    </div>
</form>
