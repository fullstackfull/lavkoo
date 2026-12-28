<?php

namespace App\Http\Requests\Vendor;

use App\Models\Coupon;
use App\Services\CouponService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CouponUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $data = [
            'coupon_type' => ['required', Rule::in(CouponService::TYPES_A_SHOP_MAY_MAKE)],
            'customer_id' => 'required_if:coupon_type,discount_on_purchase,free_delivery',
            'limit' => ['required_if:coupon_type,discount_on_purchase,free_delivery', ...Coupon::USES_PER_CUSTOMER_RULES],
            'discount_type' => 'required_if:coupon_type,discount_on_purchase',
            // The fourth panel writer of the same three figures, and the fourth that asked nothing: Coupon::MONEY_FIGURE_RULES.
            'discount' => ['required_if:coupon_type,discount_on_purchase', ...Coupon::MONEY_FIGURE_RULES],
            'min_purchase' => ['required', ...Coupon::MONEY_FIGURE_RULES],
            'max_discount' => Coupon::MONEY_FIGURE_RULES,
            'title' => 'required',
            'start_date' => 'required',
            'expire_date' => 'required',
            'code' => [
                'required',
                Rule::unique('coupons', 'code')->ignore($this->route('id')),
            ],
        ];

        if (isset($this['discount_type']) && $this['discount_type'] == 'percentage' && empty($this['max_discount'])) {
            $data['max_discount'] = ['required', ...Coupon::MONEY_FIGURE_RULES];
        }
        return $data;
    }

    public function messages(): array
    {
        $data = [
            'coupon_type.in' => translate('a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only'),
            'coupon_bearer.required_if' => translate('coupon_bearer_is_required').'!',
            'customer_id.required_if' => translate('customer_is_required').'!',
            'limit.required_if' => translate('limit_for_same_user_is_required').'!',
            'discount_type.required_if' => translate('discount_type_is_required').'!',
            'discount.required_if' => translate('discount_amount_is_required').'!',
            'min_purchase.required' => translate('minimum_purchase_is_required').'!',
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
            'limit' => translate('how_often_one_customer_may_use_it'),
            'min_purchase' => translate('minimum_purchase'),
            'max_discount' => translate('maximum_discount'),
        ];
    }
}
