{{-- What a shared coupon asks the shop to pay, shown for that choice only, and the word that an offer to pay is not yet an agreement. --}}
@use('App\Services\DiscountShares\DiscountAgreements')
@if (DiscountAgreements::areKept())
    @php($whoPays = $coupon['coupon_bearer'] ?? null)
    <div class="mt-2 {{ $whoPays === 'shared' ? '' : 'd-none' }}" id="share-of-the-shop">
        <label class="form-label" for="shop-share-percent">{{ translate('percent_of_the_discount_the_shop_pays') }} <span class="text-danger">*</span></label>
        <input type="number" class="form-control" id="shop-share-percent" name="shop_share_percent" min="1" max="99" step="0.01" required
               value="{{ $coupon['shop_share_percent'] ?? 50 }}" data-required-msg="{{ translate('the_shops_share_of_a_shared_discount_is_between_1_and_99_percent') }}"
               @disabled($whoPays !== 'shared')>
        <small class="text-muted">{{ translate('the_platform_pays_the_rest') }}</small>
    </div>
    <small class="text-muted {{ in_array($whoPays, ['seller', 'shared'], true) ? '' : 'd-none' }}" id="shop-has-to-agree">
        {{ translate('the_platform_pays_until_each_shop_agrees_in_its_own_panel') }}
    </small>
    @push('script')
        <script>
            'use strict';
            $('#coupon_bearer').on('change', function () {
                const isShared = this.value === 'shared';
                $('#share-of-the-shop').toggleClass('d-none', !isShared);
                $('#shop-share-percent').prop('disabled', !isShared);
                $('#shop-has-to-agree').toggleClass('d-none', !['seller', 'shared'].includes(this.value));
            });
        </script>
    @endpush
@endif
