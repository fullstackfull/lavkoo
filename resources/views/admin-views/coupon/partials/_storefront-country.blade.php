{{--
    The storefront a coupon is typed for (GCC-05, slice 5), shown only while coupons are kept by storefront. A new coupon chooses it: the amounts the form takes are in
    that storefront's currency, and the marks beside them follow the choice. An existing coupon shows its own and cannot change it, because its amounts were typed in
    one currency.
--}}
@use('App\Services\Storefront\CouponCountry')
@use('App\Services\Storefront\ProductCountry')
@if (CouponCountry::isTracked())
    <x-k.field :label="translate('coupon_storefront')" for="storefront-country"
               :hint="translate('the_amounts_of_a_coupon_are_in_the_currency_of_its_storefront_it_cannot_be_changed_after_the_coupon_is_added')">
        @isset($coupon)
            <input type="text" id="storefront-country" class="form-control direction-ltr"
                   value="{{ ProductCountry::label(country: CouponCountry::countryOf($coupon['id']) ?? ProductCountry::defaultCountry()) }}" disabled>
        @else
            <select class="form-select" name="storefront_country" id="storefront-country">
                @foreach (CouponCountry::options() as $country)
                    <option value="{{ $country }}" data-currency-symbol="{{ CouponCountry::currencySymbolOf(country: $country) }}"
                        {{ old('storefront_country', ProductCountry::defaultCountry()) === $country ? 'selected' : '' }}>
                        {{ ProductCountry::label(country: $country) }}
                    </option>
                @endforeach
            </select>
        @endisset
    </x-k.field>
    @unless (isset($coupon))
        @push('script')
            <script>
                'use strict';
                $('#storefront-country').on('change', function () {
                    $('.coupon-currency').text($(this).find('option:selected').data('currency-symbol'));
                });
            </script>
        @endpush
    @endunless
@endif
