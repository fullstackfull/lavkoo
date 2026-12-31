<?php

namespace App\Http\Requests\Admin;

use App\Models\Coupon;
use App\Services\Coupon\CouponsOfAGroup;
use App\Services\CouponService;
use App\Services\Storefront\CouponCountry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CouponAddRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize():bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules():array
    {
        $data = [
            'coupon_type' => ['required', Rule::in(CouponService::TYPES)],
            'title' => 'required',
            'code' => 'required|unique:coupons',
            ...CouponService::whoPaysRules(),
            ...CouponsOfAGroup::rules(),
            'seller_id' => 'required_if:coupon_type,discount_on_purchase,free_delivery',
            'customer_id' => 'required_if:coupon_type,discount_on_purchase,free_delivery',
            'limit' => ['required_if:coupon_type,discount_on_purchase,free_delivery', ...Coupon::USES_PER_CUSTOMER_RULES],
            'discount_type' => 'required_if:coupon_type,discount_on_purchase,first_order',
            // Each of these three is money an operator types, and every one of them was written unchecked: see Coupon::MONEY_FIGURE_RULES.
            'discount' => ['required_if:coupon_type,discount_on_purchase,first_order', ...Coupon::MONEY_FIGURE_RULES],
            'min_purchase' => ['required', ...Coupon::MONEY_FIGURE_RULES],
            'max_discount' => Coupon::MONEY_FIGURE_RULES,
            'start_date' => 'required',
            'expire_date' => 'required',
        ];

        if (isset($this['discount_type']) && $this['discount_type'] == 'percentage' && empty($this['max_discount'])) {
            $data['max_discount'] = ['required', ...Coupon::MONEY_FIGURE_RULES];
        }
        return $data + CouponCountry::newCouponRules();
    }

    /**
    * @return array
    * Get the validation error message
    */
    public function messages(): array
    {
        $data = [
            'coupon_bearer.required_if' => translate('coupon_bearer_is_required'),
            'shop_share_percent.*' => translate('the_shops_share_of_a_shared_discount_is_between_1_and_99_percent'),
            'seller_id.required_if' => translate('select_vendor_is_required'),
            'customer_id.required_if' => translate('select_customer_is_required'),
            'limit.required_if' => translate('limit_for_same_user_is_required'),
            'discount_type.required_if' => translate('discount_type_is_required'),
            'discount.required_if' => translate('discount_amount_is_required'),
            'min_purchase.required' => translate('minimum_purchase_is_required'),
        ];

        if (isset($this['discount_type']) && $this['discount_type'] == 'percentage' && empty($this['max_discount'])) {
            $data['max_discount.required'] = translate('max_discount_amount_is_required!');
        }
        return $data;
    }

    /** A refusal calls a field what the form calls it. */
    public function attributes(): array
    {
        return [
            'title' => translate('coupon_title'),
            'code' => translate('coupon_code'),
            'start_date' => translate('Start_Date'),
            'expire_date' => translate('expire_date'),
            'limit' => translate('limit_for_same_user'),
            'min_purchase' => translate('minimum_purchase'),
            'max_discount' => translate('maximum_discount'),
        ];
    }
}
