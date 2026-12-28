@php
    use Carbon\Carbon;

    $shopStartDate = isset($shop['vacation_start_date']) ? Carbon::parse($shop['vacation_start_date']) : now();
    $shopEndDate = isset($shop['vacation_end_date']) ? Carbon::parse($shop['vacation_end_date']) : now();
@endphp
<div class="offcanvas-sidebar offcanvas-vacation-mode k-asks" role="dialog" aria-modal="true" aria-labelledby="holiday-name">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content">
        <header class="offcanvas-header">
            <h2 id="holiday-name">{{ translate('a_holiday_for_the_shop') }}</h2>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
        </header>
        <form action="{{ route('vendor.shop.update-vacation') }}" method="post" class="k-rest" id="vendor-vacation-offcanvas-form">
            @csrf
            <input type="hidden" name="id" value="{{ $shop['id'] }}">
            <div class="offcanvas-body">
                <x-k.line kind="switch" for="holiday-is-on" :label="translate('the_holiday_counts')" :hint="translate('customers_see_your_products_but_cannot_order_during_it')">
                    <label class="switcher">
                        <input type="checkbox" name="vacation_status" id="holiday-is-on" value="1" class="switcher_input"
                            {{ $shop['vacation_status'] == 1 ? 'checked' : '' }}>
                        <span class="switcher_control"></span>
                    </label>
                </x-k.line>

                <fieldset class="k-rest__long">
                    <legend>{{ translate('how_long_are_you_away') }}</legend>
                    <div class="k-segments k-segments--fields" data-k-segments>
                        <label for="duration_type3"><input class="visually-hidden" type="radio"
                                name="vacation_duration_type" id="duration_type3" value="custom"
                                {{ !isset($shop['vacation_duration_type']) || $shop['vacation_duration_type'] == 'custom' ? 'checked' : '' }}>{{ translate('days_i_choose') }}</label>
                        <label for="duration_type1"><input class="visually-hidden" type="radio"
                                name="vacation_duration_type" id="duration_type1" value="one_day"
                                {{ isset($shop['vacation_duration_type']) && $shop['vacation_duration_type'] == 'one_day' ? 'checked' : '' }}>{{ translate('one_whole_day') }}</label>
                        <label for="duration_type2"><input class="visually-hidden" type="radio"
                                name="vacation_duration_type" id="duration_type2" value="until_change"
                                {{ isset($shop['vacation_duration_type']) && $shop['vacation_duration_type'] == 'until_change' ? 'checked' : '' }}>{{ translate('until_you_end_it') }}</label>
                    </div>
                </fieldset>

                <div class="custom-time-range-container k-rest__days start-and-end-date">
                    <x-k.field class="vacation-time-required" :label="translate('the_holiday_begins')" for="custom_time_range_start">
                        <input type="datetime-local" class="form-control" name="vacation_start_date"
                            id="custom_time_range_start" step="any" min="{{ now()->format('Y-m-d') }}T00:00"
                            value="{{ old('vacation_start_date', $shopStartDate->format('Y-m-d\TH:i')) }}" required>
                    </x-k.field>
                    <x-k.field class="vacation-time-required" :label="translate('the_holiday_ends')" for="custom_time_range_end">
                        <input type="datetime-local" class="form-control" name="vacation_end_date"
                            id="custom_time_range_end" step="any" min="{{ now()->format('Y-m-d') }}T00:00"
                            value="{{ old('vacation_end_date', $shopEndDate->format('Y-m-d\TH:i')) }}" required>
                    </x-k.field>
                    <p id="dateError" class="k-field__error" role="alert" hidden>{{ translate('start_date_cannot_be_greater_than_end_date.') }}</p>
                </div>
                @include('vendor-views.shop.partials._days-away', ['follows' => true, 'away' => $shop['vacation_status'] == 1, 'from' => $shopStartDate, 'to' => $shopEndDate])

                <x-k.field :label="translate('vacation_note')" for="vacation_note" :hint="translate('add_a_note_for_the_admin_that_will_be_displayed_while_you_are_in_vacation_mode')">
                    <textarea class="form-control" rows="4" name="vacation_note" id="vacation_note"
                        placeholder="{{ translate('for_example_we_are_back_after_the_feast') }}">{{ $shop->vacation_note }}</textarea>
                </x-k.field>
            </div>
            <footer class="offcanvas-footer k-asks__foot">
                <x-k.button type="reset">{{ translate('reset') }}</x-k.button>
                <x-k.button type="submit" variant="primary">{{ translate('save_the_holiday') }}</x-k.button>
            </footer>
        </form>
    </div>
</div>
