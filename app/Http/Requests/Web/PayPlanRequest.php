<?php

namespace App\Http\Requests\Web;

use Illuminate\Foundation\Http\FormRequest;

/** What was chosen of a product. A price, a market or a company that comes with it is not read. */
class PayPlanRequest extends FormRequest
{
    private const LONGEST_CHOICE = 191;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'quantity' => ['nullable', 'integer', 'between:1,100000'],
            'color' => ['nullable', 'string', 'max:32'],
            'variant' => ['nullable', 'string', 'max:' . self::LONGEST_CHOICE],
            'variant_key' => ['nullable', 'string', 'max:' . self::LONGEST_CHOICE],
            'provider' => ['nullable', 'string', 'regex:/^[a-z0-9_:-]{1,64}$/'],
            'coupon_code' => ['nullable', 'string', 'max:' . self::LONGEST_CHOICE],
        ];
    }

    /** @return array<string, mixed> with the options of the product, which are named as the product names them */
    public function chosen(): array
    {
        return array_filter($this->except(['provider', 'coupon_code', 'price', 'amount', 'currency', 'market']), static fn (mixed $value): bool => is_scalar($value));
    }

    public function provider(): ?string
    {
        return $this->validated('provider');
    }
}
