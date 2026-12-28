{{-- A shop's coupon as three questions: what it gives, from which basket and for whom, and its name, code and days. A new one, or with $coupon the one that is changed. --}}
@php
    $coupon ??= null;
    $sign = getCurrencySymbol(currencyCode: getCurrencyCode());
    $least = $coupon ? 0 : smallestUnitOfTheDefaultCurrency();
    $kind = old('coupon_type', $coupon['coupon_type'] ?? 'discount_on_purchase');
    $discountType = old('discount_type', $coupon['discount_type'] ?? 'amount');
    $forWhom = (string) old('customer_id', $coupon['customer_id'] ?? '0');
    $inCoins = static fn (string $figure): mixed => old($figure, $coupon ? usdToDefaultCurrencyForEditing(amount: $coupon[$figure]) : null);
    $discount = $discountType === 'percentage' ? old('discount', $coupon['discount'] ?? null) : $inCoins('discount');
    $day = static fn (string $which): ?string => old($which, $coupon ? date('Y-m-d', strtotime($coupon[$which])) : null);
@endphp
<x-k.part :title="translate('what_the_coupon_gives')">
    <div class="k-field k-part__fields">
        <span class="visually-hidden" id="coupon_type-name">{{ translate('coupon_type') }}</span>
        <x-k.choose for="coupon_type">
            <x-k.choice value="discount_on_purchase" scene="ticket" :more="translate('an_amount_or_a_percentage_of_what_is_bought')">{{ translate('discount_on_Purchase') }}</x-k.choice>
            <x-k.choice value="free_delivery" scene="van" :more="translate('the_customer_pays_nothing_for_the_delivery')">{{ translate('free_Delivery') }}</x-k.choice>
        </x-k.choose>
        <select class="form-control" id="coupon_type" name="coupon_type" aria-label="{{ translate('coupon_type') }}" required>
            <option value="discount_on_purchase" @selected($kind === 'discount_on_purchase')>{{ translate('discount_on_Purchase') }}</option>
            <option value="free_delivery" @selected($kind === 'free_delivery')>{{ translate('free_Delivery') }}</option>
        </select>
    </div>
    <div class="k-fields k-part__fields">
        <x-k.field class="free_delivery" :label="translate('discount_type')" for="discount_type">
            <x-k.choose for="discount_type" look="words" :label="translate('discount_type')">
                <x-k.choice value="amount">{{ translate('amount') }}</x-k.choice>
                <x-k.choice value="percentage">{{ translate('percentage') }} (%)</x-k.choice>
            </x-k.choose>
            <select id="discount_type" class="form-control" name="discount_type">
                <option value="amount" @selected($discountType === 'amount')>{{ translate('amount') }}</option>
                <option value="percentage" @selected($discountType === 'percentage')>{{ translate('percentage') }} (%)</option>
            </select>
        </x-k.field>
        <x-k.field class="free_delivery" :label="translate('discount_Amount')" for="discount" :error="$errors->first('discount')" required>
            <span class="k-unit">
                <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="{{ $least }}" max="1000000" name="discount" class="form-control" id="discount" value="{{ $discount }}"
                       data-example-amount="{{ translate('ex') }}: 500" data-example-percentage="{{ translate('ex') }}: 10" placeholder="{{ translate('ex') }}: 500">
                <span class="k-unit__of" data-k-when="!discount_type=percentage">{{ $sign }}</span>
                <span class="k-unit__of" id="discount_percent">%</span>
            </span>
        </x-k.field>
        <x-k.field class="free_delivery" id="max-discount" :label="translate('maximum_discount')" for="maximum discount" :error="$errors->first('max_discount')" :help="translate('a_percentage_gives_no_more_than_this_however_large_the_basket_is')">
            <span class="k-unit">
                <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="{{ $least }}" max="1000000" name="max_discount" class="form-control" id="maximum discount" value="{{ $inCoins('max_discount') }}" placeholder="{{ translate('ex') }}: 5000">
                <span class="k-unit__of">{{ $sign }}</span>
            </span>
        </x-k.field>
    </div>
</x-k.part>

<x-k.part :title="translate('from_which_basket_and_for_whom')">
    <div class="k-fields k-part__fields">
        <x-k.field :label="translate('minimum_purchase')" for="minimum purchase" :error="$errors->first('min_purchase')" required>
            <span class="k-unit">
                <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" min="{{ $least }}" max="1000000" name="min_purchase" class="form-control" id="minimum purchase" value="{{ $inCoins('min_purchase') }}" placeholder="{{ translate('ex') }}: 100" required>
                <span class="k-unit__of">{{ $sign }}</span>
            </span>
        </x-k.field>
        <x-k.field :label="translate('how_often_one_customer_may_use_it')" for="coupon_limit" :error="$errors->first('limit')" required>
            <input type="number" name="limit" min="0" value="{{ old('limit', $coupon['limit'] ?? null) }}" id="coupon_limit" class="form-control" placeholder="{{ translate('ex') }}: 10">
        </x-k.field>
        <x-k.field class="coupon_type" :label="translate('for_whom')" for="coupon-customer" :error="$errors->first('customer_id')" required>
            <select class="custom-select" name="customer_id" id="coupon-customer">
                <option value="0" @selected($forWhom === '0')>{{ translate('All_Customer') }}</option>
                @foreach ($customers as $customer)
                    <option value="{{ $customer->id }}" @selected($forWhom === (string) $customer->id)>{{ $customer->f_name . ' ' . $customer->l_name }}</option>
                @endforeach
            </select>
        </x-k.field>
    </div>
</x-k.part>

<x-k.part :title="translate('its_name_its_code_and_its_days')">
    <div class="k-fields k-part__fields">
        <x-k.field :label="translate('coupon_title')" for="title" :error="$errors->first('title')" required>
            <input type="text" name="title" class="form-control" value="{{ old('title', $coupon['title'] ?? null) }}" id="title" placeholder="{{ translate('title') }}" required>
        </x-k.field>
        <x-k.field :label="translate('coupon_code')" for="code" :error="$errors->first('code')" required>
            <span class="k-joined">
                <input type="text" name="code" value="{{ old('code', $coupon['code'] ?? null) }}" class="form-control direction-ltr" id="code" placeholder="{{ translate('ex') }}: EID100" required>
                <button type="button" class="k-round" id="generateCode" aria-label="{{ translate('generate_code') }}" data-k-tip="{{ translate('generate_code') }}"><x-k.icon name="refresh" /></button>
            </span>
        </x-k.field>
        <x-k.field :label="translate('Start_Date')" for="start_date" :error="$errors->first('start_date')" required>
            <input id="start_date" type="date" name="start_date" value="{{ $day('start_date') }}" class="form-control" required>
        </x-k.field>
        <x-k.field :label="translate('expire_date')" for="expire_date" :error="$errors->first('expire_date')" required>
            <input id="expire_date" type="date" name="expire_date" value="{{ $day('expire_date') }}" class="form-control" required>
        </x-k.field>
    </div>
</x-k.part>
