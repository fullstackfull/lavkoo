<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Enums\Markets\CustomerEmail;
use Illuminate\Validation\Rule;

/** What one market asks of its customers about their e-mail address. Empty takes the decision back, and the market asks as it did before. */
class CustomerEmailRequest extends StorefrontDefaultRequest
{
    private const FIELD = 'customer_email';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [self::FIELD => ['nullable', Rule::enum(CustomerEmail::class)]];
    }

    public function rule(): ?CustomerEmail
    {
        return $this->enum(self::FIELD, CustomerEmail::class);
    }
}
