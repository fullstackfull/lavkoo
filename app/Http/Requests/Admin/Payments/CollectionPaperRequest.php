<?php

namespace App\Http\Requests\Admin\Payments;

use App\Services\Payments\Panel\MarketsOfTheShop;
use Illuminate\Foundation\Http\FormRequest;

/** What a paper says: which market, which document, what the provider answered, and its days. */
class CollectionPaperRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'market' => ['required', 'string', static fn (string $name, mixed $value, callable $fail) => app(MarketsOfTheShop::class)->find(market: $value) !== null ?: $fail(translate('choose_a_market'))],
            'document' => ['required', 'string', 'max:190'],
            'provider_said' => ['required', 'string', 'max:190'],
            'from' => ['required', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
