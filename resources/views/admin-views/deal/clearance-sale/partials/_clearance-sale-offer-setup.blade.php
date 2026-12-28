{{-- The rules of the clearance: its days, how much it takes off, its hours, and whether the home page shows it. The tag beside it follows. --}}
<form action="{{ route('admin.deal.clearance-sale.update-config') }}" method="POST" class="k-pane k-sheet" data-k-rules>
    @csrf
    <input type="hidden" name="setup_by" value="admin">

    <x-k.part :title="translate('from_when_until_when')" :lead="translate('it_holds_from_the_morning_of_the_first_day_to_the_night_of_the_last')">
        <div class="k-part__fields">
            <div class="k-field">
                <label class="k-field__label" for="clearance_sale_duration">{{ translate('Duration') }}<span class="k-field__required" aria-hidden="true">*</span></label>
                <span class="k-with-mark">
                    <x-k.icon name="calendar" :size="16" />
                    @if($clearanceConfig?->duration_start_date && $clearanceConfig?->duration_end_date)
                        <input type="text" id="clearance_sale_duration" dir="ltr" class="js-daterangepicker-times-sec form-control" name="clearance_sale_duration" data-k-name="{{ translate('Duration') }}"
                               value="{{ $clearanceConfig?->duration_start_date?->format('m/d/Y h:i:s A') }} - {{ $clearanceConfig?->duration_end_date?->format('m/d/Y h:i:s A') }}">
                    @else
                        <input type="text" id="clearance_sale_duration" dir="ltr" class="js-daterangepicker-times-sec form-control" name="clearance_sale_duration" data-k-name="{{ translate('Duration') }}">
                    @endif
                </span>
            </div>
        </div>
    </x-k.part>

    <x-k.part :title="translate('how_much_does_it_take_off')">
        <div class="k-part__fields">
            <div class="k-choices" role="radiogroup" aria-label="{{ translate('Discount_Type') }}">
                <div class="k-choice">
                    <input type="radio" class="form-check-input radio--input clearance-sale-discount" value="flat" name="discount_type"
                           id="flat" {{ is_null($clearanceConfig) || $clearanceConfig?->discount_type == 'flat' ? 'checked' : '' }}>
                    <label for="flat">{{ translate('one_discount_for_every_piece') }}</label>
                    <p>{{ translate('saving_writes_it_on_every_product_that_is_in_the_sale') }}</p>
                </div>
                <div class="k-choice">
                    <input type="radio" class="form-check-input radio--input clearance-sale-discount" value="product_wise" name="discount_type"
                           id="product" {{ $clearanceConfig?->discount_type == 'product_wise' ? 'checked' : '' }}>
                    <label for="product">{{ translate('product_by_product') }}</label>
                    <p>{{ translate('you_say_it_for_each_one_when_you_add_it') }}</p>
                </div>
            </div>
            <div class="k-field clearance-sale-discount-flat {{ $clearanceConfig?->discount_type == 'product_wise' ? 'd--none' : '' }}">
                <label class="k-field__label" for="clearance_discount_amount">{{ translate('Discount_Amount') }}<span class="k-field__required" aria-hidden="true">*</span></label>
                <span class="k-share-field"><input type="text" inputmode="numeric" class="form-control" min="1" max="100" pattern="[0-9]*" id="clearance_discount_amount" data-k-name="{{ translate('Discount_Amount') }}"
                       name="discount_amount" placeholder="{{ translate('ex') }} : {{ '10' }}"
                       value="{{ $clearanceConfig?->discount_amount }}"><b>%</b></span>
            </div>
        </div>
    </x-k.part>

    <x-k.part :title="translate('in_which_hours')" :lead="translate('outside_them_the_products_have_their_usual_price')">
        <div class="k-part__fields">
            <div class="k-choices" role="radiogroup" aria-label="{{ translate('Offer_Active_Time') }}">
                <div class="k-choice">
                    <input type="radio" class="form-check-input radio--input offer-active-time" value="always" name="offer_active_time"
                           id="always" {{ is_null($clearanceConfig) || $clearanceConfig?->offer_active_time == 'always' ? 'checked' : '' }}>
                    <label for="always">{{ translate('the_whole_day') }}</label>
                </div>
                <div class="k-choice">
                    <input type="radio" class="form-check-input radio--input offer-active-time" value="specific_time" name="offer_active_time"
                           id="specificTime" {{ $clearanceConfig?->offer_active_time == 'specific_time' ? 'checked' : '' }}>
                    <label for="specificTime">{{ translate('some_hours_of_every_day') }}</label>
                </div>
            </div>
            <div class="k-field offer-active-time-section {{ $clearanceConfig?->offer_active_time != 'specific_time' ? 'd--none' : '' }}">
                <label class="k-field__label" for="offer_active_range">{{ translate('from_which_hour_to_which') }}</label>
                <span class="k-with-mark">
                    <x-k.icon name="clock" :size="16" />
                    @if($clearanceConfig?->offer_active_range_start && $clearanceConfig?->offer_active_range_end)
                        <input type="text" id="offer_active_range" dir="ltr" class="js-daterangepicker-time-only form-control" name="offer_active_range" data-k-name="{{ translate('in_which_hours') }}"
                               value="{{ $clearanceConfig?->offer_active_range_start?->format('h:i:s A') }} - {{ $clearanceConfig?->offer_active_range_end?->format('h:i:s A') }}">
                    @else
                        <input type="text" id="offer_active_range" dir="ltr" class="js-daterangepicker-time-only form-control" name="offer_active_range" data-k-name="{{ translate('in_which_hours') }}">
                    @endif
                </span>
            </div>
        </div>
    </x-k.part>

    <x-k.part :title="translate('on_the_home_page')">
        <div class="k-part__fields">
            <label class="k-at-home" for="show_in_homepage">
                <input type="checkbox" name="show_in_homepage" id="show_in_homepage" class="form-check-input checkbox--input" value="1" data-k-name="{{ translate('on_the_home_page') }}"
                    {{ $clearanceConfig?->show_in_homepage == 1 ? 'checked' : '' }}>
                <span><b>{{ translate('also_show_in_home_page') }}</b><small>{{ translate('enable_this_option_to_display_clearance_products_with_other_stores_product') }}</small></span>
            </label>
        </div>
    </x-k.part>

    <x-k.save :making="!$clearanceConfig">
        <a class="btn btn-secondary px-4" href="{{ route('admin.deal.clearance-sale.index') }}">{{ translate('Reset') }}</a>
        @if($clearanceConfig)
            <button class="btn btn-primary px-4" type="submit" @disabled(!$mayChangeTheSale)>{{ translate('Update') }}</button>
        @else
            <button class="btn btn-primary px-4" type="submit" @disabled(!$mayChangeTheSale)>{{ translate('Save') }}</button>
        @endif
    </x-k.save>
</form>
