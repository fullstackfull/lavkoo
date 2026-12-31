{{-- A coupon as four questions: what it gives, how much, for whom and at whose cost, and its name, code and days. A new one, or with $coupon the one that is changed. --}}
@php
    use App\Services\DiscountShares\DiscountAgreements;

    $coupon ??= null;
    $sign = getCurrencySymbol(currencyCode: getCurrencyCode());
    // What an old coupon holds may be finer than a coin, and is not refused for it.
    $smallest = $coupon ? 0 : smallestUnitOfTheDefaultCurrency();
    $step = $coupon ? 'any' : smallestUnitOfTheDefaultCurrency();
    $kind = $coupon['coupon_type'] ?? old('coupon_type', 'discount_on_purchase');
    $discountType = $coupon['discount_type'] ?? old('discount_type', 'amount');
    $whoPays = $coupon['coupon_bearer'] ?? null;
@endphp
<x-k.part :title="translate('what_the_coupon_gives')">
    <div class="k-field k-part__fields">
        <span class="visually-hidden" id="coupon_type-name">{{ translate('coupon_type') }}</span>
        <x-k.choose for="coupon_type" class="k-choices--many">
            <x-k.choice value="discount_on_purchase" scene="ticket" :more="translate('an_amount_or_a_percentage_of_what_is_bought')">{{ translate('discount_on_Purchase') }}</x-k.choice>
            <x-k.choice value="free_delivery" scene="van" :more="translate('the_customer_pays_nothing_for_the_delivery')">{{ translate('free_Delivery') }}</x-k.choice>
            <x-k.choice value="first_order" scene="gift" :more="translate('for_who_has_not_ordered_before')">{{ translate('first_Order') }}</x-k.choice>
        </x-k.choose>
        <div class="select-wrapper">
            <select class="form-select" id="coupon_type" name="coupon_type" aria-label="{{ translate('coupon_type') }}" data-required-msg="{{ translate('coupon_type_is_required') }}" required>
                <option disabled>{{ translate('select_coupon_type') }}</option>
                <option value="discount_on_purchase" @selected($kind === 'discount_on_purchase')>{{ translate('discount_on_Purchase') }}</option>
                <option value="free_delivery" @selected($kind === 'free_delivery')>{{ translate('free_Delivery') }}</option>
                <option value="first_order" @selected($kind === 'first_order')>{{ translate('first_Order') }}</option>
            </select>
        </div>
    </div>
    <div class="k-part__fields">@include('admin-views.coupon.partials._storefront-country', $coupon ? ['coupon' => $coupon] : [])
        @include('admin-views.coupon.partials._group', $coupon ? ['coupon' => $coupon] : [])
    </div>
</x-k.part>

<x-k.part :title="translate('the_amounts_of_the_coupon')">
    <div class="k-fields k-part__fields">
        <x-k.field class="free_delivery is-whole" :label="translate('discount_type')" for="discount_type">
            <x-k.choose for="discount_type" look="words" :label="translate('discount_type')">
                <x-k.choice value="amount">{{ translate('amount') }}</x-k.choice>
                <x-k.choice value="percentage">{{ translate('percentage') }} (%)</x-k.choice>
            </x-k.choose>
            <div class="select-wrapper">
                <select id="discount_type" class="form-select" name="discount_type">
                    <option value="amount" @selected($discountType === 'amount')>{{ translate('amount') }}</option>
                    <option value="percentage" @selected($discountType === 'percentage')>{{ translate('percentage') }} (%)</option>
                </select>
            </div>
        </x-k.field>
        <x-k.field class="free_delivery" :label="translate('discount_Amount')" for="discount" required>
            <span class="k-unit">
                <input type="number" step="{{ $step }}" min="{{ $smallest }}" max="1000000" name="discount" class="form-control" id="discount" value="{{ $coupon ? ($discountType === 'amount' ? usdToDefaultCurrencyForEditing(amount: $coupon['discount']) : $coupon['discount']) : old('discount') }}"
                       data-required-msg="{{ translate('discount_amount_is_required') }}" data-example-amount="{{ translate('ex') }}: 500" data-example-percentage="{{ translate('ex') }}: 10" placeholder="{{ translate('ex') }}: 500">
                <span class="k-unit__of" id="discount_currency"><span class="coupon-currency">{{ $sign }}</span></span>
                <span class="k-unit__of" id="discount_percent">%</span>
            </span>
        </x-k.field>
        <x-k.field class="free_delivery" id="max-discount" :label="translate('maximum_discount')" for="maximum discount">
            <span class="k-unit">
                <input type="number" step="{{ $step }}" min="{{ $smallest }}" max="1000000" name="max_discount" class="form-control" id="maximum discount" value="{{ $coupon ? usdToDefaultCurrencyForEditing(amount: $coupon['max_discount']) : old('max_discount') }}"
                       placeholder="{{ translate('ex') }} : 5000">
                <span class="k-unit__of"><span class="coupon-currency">{{ $sign }}</span></span>
            </span>
        </x-k.field>
        <x-k.field :label="translate('minimum_purchase')" for="minimum purchase" required>
            <span class="k-unit">
                <input type="number" step="{{ $step }}" min="{{ $smallest }}" max="1000000" name="min_purchase" class="form-control" id="minimum purchase" value="{{ $coupon ? usdToDefaultCurrencyForEditing(amount: $coupon['min_purchase']) : old('min_purchase') }}"
                       data-required-msg="{{ translate('Minimum_purchase_field_is_required') }}" placeholder="{{ translate('ex') }} : 100" required>
                <span class="k-unit__of"><span class="coupon-currency">{{ $sign }}</span></span>
            </span>
        </x-k.field>
    </div>
</x-k.part>

<x-k.part class="first_order" :title="translate('for_whom_and_at_whose_cost')">
    <div class="k-fields k-part__fields">
        <x-k.field class="coupon_type" :label="translate('customer')" for="coupon-customer" required>
            <select class="custom-select" name="customer_id" id="coupon-customer" data-choices="customers" data-required-msg="{{ translate('select_customer') }}">
                <option disabled @selected(!$coupon)>{{ translate('select_customer') }}</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer['id'] }}" @selected($coupon && $coupon['customer_id'] == $customer['id'])>{{ $customer['text'] }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('limit_for_same_user')" for="coupon_limit" required>
            <input type="number" name="limit" min="0" value="{{ $coupon['limit'] ?? old('limit') }}" id="coupon_limit" class="form-control" placeholder="{{ translate('ex') }}: 10" data-required-msg="{{ translate('limit_for_same_user') }}">
        </x-k.field>
        <x-k.field class="is-whole" :label="translate('coupon_bearer')" for="coupon_bearer" required>
            <x-k.choose for="coupon_bearer" look="words" :label="translate('coupon_bearer')">
                <x-k.choice value="inhouse">{{ translate('admin') }}</x-k.choice>
                <x-k.choice value="seller">{{ translate('vendor') }}</x-k.choice>
                @if (DiscountAgreements::areKept())
                    <x-k.choice value="shared">{{ translate('shared_by_the_platform_and_the_vendor') }}</x-k.choice>
                @endif
            </x-k.choose>
            <div class="select-wrapper">
                <select class="form-select" name="coupon_bearer" id="coupon_bearer" required data-required-msg="{{ translate('coupon_bearer_is_required') }}">
                    <option disabled @selected($whoPays === null)>{{ translate('select_coupon_bearer') }}</option>
                    <option value="seller" @selected($whoPays === 'seller')>{{ translate('vendor') }}</option>
                    <option value="inhouse" @selected($whoPays === 'inhouse')>{{ translate('admin') }}</option>
                    @if (DiscountAgreements::areKept())
                        <option value="shared" @selected($whoPays === 'shared')>{{ translate('shared_by_the_platform_and_the_vendor') }}</option>
                    @endif
                </select>
            </div>
            @include('admin-views.coupon.partials._share-of-the-shop', $coupon ? ['coupon' => $coupon] : [])
        </x-k.field>
        <x-k.field class="coupon_by" :label="translate('vendor')" for="vendor_wise_coupon" required>
            <select class="custom-select" name="seller_id" id="vendor_wise_coupon" data-required-msg="{{ translate('vendor_field_is_required') }}">
                <option disabled @selected(!$coupon)>{{ translate('select_vendor') }}</option>
                @if ($coupon)
                    <option value="0" @selected($coupon['seller_id'] == '0')>{{ translate('all_Vendor') }}</option>
                    @if ($coupon['coupon_bearer'] == 'inhouse')
                        <option value="inhouse" @selected(is_null($coupon['seller_id']))>{{ getInHouseShopConfig(key: 'name') }}</option>
                    @endif
                    @foreach ($sellers as $seller)
                        <option value="{{ $seller->id }}" @selected($coupon['seller_id'] == $seller->id)>{{ $seller?->shop?->name }}</option>
                    @endforeach
                @endif
            </select>
        </x-k.field>
    </div>
</x-k.part>

<x-k.part :title="translate('its_name_its_code_and_its_days')">
    <div class="k-fields k-part__fields">
        <x-k.field class="form-group" :label="translate('coupon_title')" for="title" required>
            <input type="text" name="title" class="form-control" value="{{ $coupon['title'] ?? old('title') }}" id="title" data-maxlength="80" maxlength="80" placeholder="{{ translate('title') }}" required data-required-msg="{{ translate('coupon_title_is_required') }}">
            <x-k.room :most="80" />
        </x-k.field>
        <x-k.field :label="translate('coupon_code')" for="code" required>
            <span class="k-joined">
                <input type="text" name="code" value="{{ $coupon['code'] ?? '' }}" class="form-control direction-ltr" id="code" placeholder="{{ translate('ex') }}: EID100" required data-required-msg="{{ translate('coupon_code_is_required') }}">
                <button type="button" class="k-round" id="generateCode" aria-label="{{ translate('generate_code') }}" data-k-tip="{{ translate('generate_code') }}"><x-k.icon name="refresh" /></button>
            </span>
        </x-k.field>
        <x-k.field :label="translate('Start_Date')" for="start_date" required>
            <input id="start_date" type="date" name="start_date" value="{{ $coupon ? date('Y-m-d', strtotime($coupon['start_date'])) : old('start_date') }}" class="form-control" data-required-msg="{{ translate('Start_Date') }}" required>
        </x-k.field>
        <x-k.field :label="translate('expire_date')" for="expire_date" required>
            <input id="expire_date" type="date" name="expire_date" value="{{ $coupon ? date('Y-m-d', strtotime($coupon['expire_date'])) : old('expire_date') }}" class="form-control" data-required-msg="{{ translate('expire_date') }}" required>
        </x-k.field>
    </div>
</x-k.part>

<x-k.save :making="!$coupon">
    <button type="reset" class="btn btn-secondary px-4">{{ translate('reset') }}</button>
    <button type="submit" class="btn btn-primary px-4">{{ translate($coupon ? 'save_Changes' : 'add_the_coupon') }}</button>
</x-k.save>
<span id="coupon-bearer-url" data-url="{{ route('admin.coupon.ajax-get-vendor') }}"></span>
@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/coupon.js') }}"></script>
@endpush
