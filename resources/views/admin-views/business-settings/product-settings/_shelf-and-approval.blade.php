@use('App\Services\Catalog\LeastMargin')
@use('App\Services\Catalog\LowShelves')
@use('App\Services\Checkout\UnitsHeldWhilePaying')
@use('App\Services\Marketplace\ProductReview\TheChangeAsItsSellerReadsIt')
@use('App\Services\Marketplace\ProductReview\WhatIsLookedAt')
@php
    $partsLookedAt = app(WhatIsLookedAt::class)->parts();
    $newProductApproval = getWebConfig('new_product_approval');
    $productWiseShippingCostApproval = getWebConfig('product_wise_shipping_cost_approval');
@endphp
<div class="k-stockroom">
    <section class="k-pane k-lowline" data-k-part="{{ translate('Re-order_Level') }}">
        <h2>{{ translate('Re-order_Level') }}</h2>
        <p>{{ translate('Set_the_stock_limit_for_the_reorder_level_vendors_can_see_all_products_that_need_to_be_restocked_in_a_section_when_they_reach_this_re-order_level') }}</p>
        <div class="k-lowline__say">
            <label for="stock_limit">{{ translate('ask_to_restock_when_there_are_left') }}</label>
            <input type="number" class="form-control" name="stock_limit" id="stock_limit" data-k-name="{{ translate('Re-order_Level_Amount') }}" placeholder="{{ translate('ex') . ': ' . '100' }}" value="{{ $stockLimit?->value }}" min="0">
            <x-k.counted of="piece" field="stock_limit" :count="$stockLimit?->value" />
        </div>
        <p>{{ translate('a_letter_about_your_own_goods_that_run_low') }}</p>
        <div class="k-lowline__say">
            <label for="{{ LowShelves::SETTING }}">{{ translate('send_it') }}</label>
            <select class="form-select" name="{{ LowShelves::SETTING }}" id="{{ LowShelves::SETTING }}">
                @foreach ([LowShelves::NONE => 'never', LowShelves::AT_ONCE => 'as_soon_as_something_runs_low', LowShelves::DAILY => 'every_morning', LowShelves::BOTH => 'every_morning_and_as_soon_as_something_runs_low'] as $when => $words)
                    <option value="{{ $when }}" @selected(LowShelves::letters() === $when)>{{ translate($words) }}</option>
                @endforeach
            </select>
        </div>
        <div class="k-lowline__say">
            <label for="{{ LowShelves::ADDRESS }}">{{ translate('to') }}</label>
            <input type="email" class="form-control" dir="ltr" name="{{ LowShelves::ADDRESS }}" id="{{ LowShelves::ADDRESS }}" value="{{ getWebConfig(name: LowShelves::ADDRESS) }}" placeholder="{{ getWebConfig(name: 'company_email') }}">
        </div>
        <p>{{ translate('the_last_piece_is_kept_for_the_customer_who_is_paying_for_it') }}</p>
        <div class="k-lowline__say">
            <label for="minutes_held_while_paying">{{ translate('keep_it_for_them_for') }}</label>
            <input type="number" class="form-control" name="minutes_held_while_paying" id="minutes_held_while_paying" value="{{ UnitsHeldWhilePaying::minutes() }}" min="0" max="{{ UnitsHeldWhilePaying::MOST_MINUTES }}" inputmode="numeric">
            <x-k.counted of="minute" field="minutes_held_while_paying" :count="UnitsHeldWhilePaying::minutes()" />
        </div>
        <p>{{ translate('you_are_told_when_the_price_of_your_goods_is_too_close_to_their_cost_no_price_changes') }}</p>
        <div class="k-lowline__say">
            <label for="{{ LeastMargin::SETTING }}">{{ translate('least_margin_over_the_cost') }}</label>
            <input type="number" class="form-control" name="{{ LeastMargin::SETTING }}" id="{{ LeastMargin::SETTING }}" value="{{ LeastMargin::percent() }}" min="0" max="{{ LeastMargin::MOST_PERCENT }}" step="any" inputmode="decimal">
            <span aria-hidden="true">%</span>
        </div>
        <div class="k-lowline__shelf" aria-hidden="true">
            @foreach ([8, 8, 8, 2, 8, 1, 8] as $left)
                <span @class(['is-low' => $left < 3])>@for ($i = 0; $i < 8; $i++)<i @class(['is-gone' => $i >= $left])></i>@endfor</span>
            @endforeach
        </div>
    </section>

    <section class="k-pane k-lets" data-k-part="{{ translate('need_product_approval') }}">
        <h2>{{ translate('need_product_approval') }}</h2>
        <p>{{ translate('choose_in_which_cases_need_approval_for_the_vendor_products') }}</p>
        <div class="k-lets__line">
            <span class="k-lets__stamp" data-k-follows="new_product_approval" aria-hidden="true"><x-k.icon name="check" :size="20" /></span>
            <x-k.line :label="translate('new_Product')" for="new-product-approval" :hint="translate('vendors_need_admin_approval_to_add_new_product_to_their_shop')" kind="switch">
                <x-slot:ask><p class="k-line__hint">{{ translate('you_can_see_all_the_request_from') }} <a href="{{ route('admin.products.list', ['vendor', 'request_status' => '0']) }}" target="_blank">{{ translate('new_products_request') }}</a></p></x-slot:ask>
                <label class="switcher" for="new-product-approval">
                    <input class="switcher_input" type="checkbox" name="new_product_approval" id="new-product-approval" value="1" {{ $newProductApproval == 1 ? 'checked' : '' }}>
                    <span class="switcher_control"></span>
                </label>
            </x-k.line>
        </div>
        <div class="k-lets__line">
            <span class="k-lets__stamp" data-k-follows="product_wise_shipping_cost_approval" aria-hidden="true"><x-k.icon name="check" :size="20" /></span>
            <x-k.line :label="translate('Update_Product_Wise_Shipping_Cost')" for="product-wise-shipping" :hint="translate('vendors_need_approval_from_the_admin_before_their_updated_shipping_cost_is_applied.')" kind="switch">
                <x-slot:ask><p class="k-line__hint">{{ translate('shipping_cost_updates_require_admin_approval_before_going_live') }}</p></x-slot:ask>
                <label class="switcher" for="product-wise-shipping">
                    <input class="switcher_input" name="product_wise_shipping_cost_approval" type="checkbox" id="product-wise-shipping" value="1" {{ $productWiseShippingCostApproval == 1 ? 'checked' : '' }}>
                    <span class="switcher_control"></span>
                </label>
            </x-k.line>
        </div>
        <fieldset class="k-lets__parts">
            <legend>{{ translate('when_a_seller_changes_an_approved_product') }}</legend>
            <p>{{ translate('what_you_choose_here_waits_for_you_and_the_approved_product_stays_on_sale_until_then') }} <a href="{{ route('admin.marketplace.product-changes.index') }}" target="_blank">{{ translate('changes_of_approved_products') }}</a></p>
            <div>
                @foreach (TheChangeAsItsSellerReadsIt::words() as $part => $label)
                    <label><input class="visually-hidden" type="checkbox" name="{{ WhatIsLookedAt::SETTING }}[]" value="{{ $part }}" @checked(in_array($part, $partsLookedAt, true))><span>{{ $label }}</span></label>
                @endforeach
            </div>
        </fieldset>
    </section>
</div>
