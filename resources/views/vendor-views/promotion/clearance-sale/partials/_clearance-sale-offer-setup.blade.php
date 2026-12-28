{{-- The three rules of the window: its days, how much it takes off, and its hours. The days and the hours are sent in the one field each that the server reads; deals.js writes them there. --}}
@php
    use App\Services\Deals\TheLastPieces;

    $written = TheLastPieces::writtenInItsForm(sale: $clearanceConfig, daysSent: old('clearance_sale_duration'), hoursSent: old('offer_active_range'));
    $kindOfDiscount = old('discount_type', $clearanceConfig?->discount_type ?? 'flat');
    $kindOfHours = old('offer_active_time', $clearanceConfig?->offer_active_time ?? 'always');
@endphp
<form action="{{ route('vendor.clearance-sale.update-config') }}" method="POST" class="k-pane k-sheet k-front__rules" data-k-rules>
    @csrf
    <input type="hidden" name="setup_by" value="vendor">
    <input type="hidden" id="clearance_sale_duration" name="clearance_sale_duration" data-k-counts data-k-name="{{ translate('the_days_of_the_clearance') }}" value="{{ $written['days'] }}">
    <input type="hidden" id="offer_active_range" name="offer_active_range" data-k-counts data-k-name="{{ translate('in_which_hours') }}" value="{{ $written['hours'] }}">

    <div class="k-three-rules">
        <section>
            <h2>{{ translate('from_when_until_when') }}</h2>
            <p>{{ translate('it_holds_from_the_morning_of_the_first_day_to_the_night_of_the_last') }}</p>
            <x-k.field :label="translate('from')" for="clearance_first_day" :data-k-needs="translate('the_days_of_the_clearance')" :error="$errors->first('clearance_sale_duration')" required>
                <input type="date" id="clearance_first_day" class="form-control" value="{{ $written['from'] }}" required>
            </x-k.field>
            <x-k.field :label="translate('until')" for="clearance_last_day" :data-k-needs="translate('the_days_of_the_clearance')" required>
                <input type="date" id="clearance_last_day" class="form-control" value="{{ $written['until'] }}" min="{{ $written['from'] }}" required>
            </x-k.field>
        </section>

        <section>
            <h2>{{ translate('how_much_does_it_take_off') }}</h2>
            <div class="k-choices" role="radiogroup" aria-label="{{ translate('Discount_Type') }}">
                <div class="k-choice">
                    <input type="radio" class="form-check-input clearance-sale-discount" value="flat" name="discount_type" data-k-name="{{ translate('Discount_Type') }}" id="flat" @checked($kindOfDiscount !== 'product_wise')>
                    <label for="flat">{{ translate('one_discount_for_every_piece') }}</label>
                    <p>{{ translate('saving_writes_it_on_every_product_that_is_in_the_sale') }}</p>
                </div>
                <div class="k-choice">
                    <input type="radio" class="form-check-input clearance-sale-discount" value="product_wise" name="discount_type" data-k-name="{{ translate('Discount_Type') }}" id="product" @checked($kindOfDiscount === 'product_wise')>
                    <label for="product">{{ translate('product_by_product') }}</label>
                    <p>{{ translate('you_say_it_for_each_one_when_you_add_it') }}</p>
                </div>
            </div>
            <div class="clearance-sale-discount-flat {{ $kindOfDiscount === 'product_wise' ? 'd--none' : '' }}">
                <x-k.field :label="translate('Discount_Amount')" for="clearance_discount_amount" :error="$errors->first('discount_amount')" required>
                    <span class="k-share-field"><input type="text" inputmode="numeric" class="form-control" min="0" max="100" pattern="[0-9]*" id="clearance_discount_amount"
                           name="discount_amount" placeholder="{{ translate('ex') }} : {{ '10' }}"
                           value="{{ old('discount_amount', $clearanceConfig?->discount_amount ?? 0) }}"><b>%</b></span>
                </x-k.field>
            </div>
        </section>

        <section>
            <h2>{{ translate('in_which_hours') }}</h2>
            <p>{{ translate('outside_them_the_products_have_their_usual_price') }}</p>
            <div class="k-choices" role="radiogroup" aria-label="{{ translate('Offer_Active_Time') }}">
                <div class="k-choice">
                    <input type="radio" class="form-check-input offer-active-time" value="always" name="offer_active_time" data-k-name="{{ translate('Offer_Active_Time') }}" id="always" @checked($kindOfHours !== 'specific_time')>
                    <label for="always">{{ translate('the_whole_day') }}</label>
                </div>
                <div class="k-choice">
                    <input type="radio" class="form-check-input offer-active-time" value="specific_time" name="offer_active_time" data-k-name="{{ translate('Offer_Active_Time') }}" id="specificTime" @checked($kindOfHours === 'specific_time')>
                    <label for="specificTime">{{ translate('some_hours_of_every_day') }}</label>
                </div>
            </div>
            <div class="offer-active-time-section {{ $kindOfHours !== 'specific_time' ? 'd--none' : '' }}">
                <div class="k-two-hours">
                    <x-k.field :label="translate('from')" for="clearance_opens" :error="$errors->first('offer_active_range')">
                        <input type="time" id="clearance_opens" class="form-control" value="{{ $written['opens'] }}">
                    </x-k.field>
                    <x-k.field :label="translate('until')" for="clearance_closes">
                        <input type="time" id="clearance_closes" class="form-control" value="{{ $written['closes'] }}">
                    </x-k.field>
                </div>
                <p class="k-front__wrong" data-k-hours-wrong hidden><x-k.icon name="alert" :size="16" />{{ translate('the_hours_end_before_they_begin_so_nobody_will_see_the_sale') }}</p>
            </div>
        </section>
    </div>

    <x-k.save :making="!$clearanceConfig">
        <a class="btn btn-secondary px-4" href="{{ route('vendor.clearance-sale.index') }}">{{ translate('Reset') }}</a>
        @if($clearanceConfig)
            <button class="btn btn--primary px-4" type="submit">{{ translate('Update') }}</button>
        @else
            <button class="btn btn--primary px-4" type="submit">{{ translate('Save') }}</button>
        @endif
    </x-k.save>
</form>
