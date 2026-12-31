<?php

namespace App\Http\Requests\API\v1;

use App\Services\Refund\ExchangeOfAReturn;
use App\Services\Refund\ReasonsForAReturn;
use Illuminate\Validation\Rule;

/** What a request for a return may say beside its reason, on the website and in the app. An app that says none of it asks as it always did. */
final class ReturnRequestRules
{
    /** @return array<string, list<mixed>> */
    public static function all(): array
    {
        return [
            'reason_code' => ['nullable', 'string', Rule::in(ReasonsForAReturn::offered())],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'wanted' => ['nullable', 'string', Rule::in([ExchangeOfAReturn::THE_MONEY, ExchangeOfAReturn::ANOTHER_ONE])],
            'wanted_variant' => ['nullable', 'string', 'max:255'],
        ];
    }
}
