<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Services\Storefront\LifecycleActor;
use App\Services\Storefront\StorefrontTaxWriter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The tax a country's orders are taxed with, as the owner gives it: rates on the whole order, rates on each product, or none. */
class MarketTaxRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(StorefrontTaxWriter::TYPES)],
            'is_included' => ['nullable', 'boolean'],
            'rates' => ['array', 'max:5'],
            'rates.*.name' => ['nullable', 'required_with:rates.*.rate', 'string', 'max:191'],
            'rates.*.rate' => ['nullable', 'required_with:rates.*.name', 'numeric', 'max:100', 'regex:/^\d{1,3}(\.\d{1,3})?$/'],
        ];
    }

    /** @return list<array{name: string, rate: string}> the lines that were filled in */
    public function rates(): array
    {
        return array_values(array_map(
            static fn (array $line): array => ['name' => trim((string) $line['name']), 'rate' => trim((string) $line['rate'])],
            array_filter((array) $this->validated('rates'), static fn (array $line): bool => filled($line['name'] ?? null)),
        ));
    }

    public function person(): string
    {
        return LifecycleActor::nameOf(auth('admin')->user());
    }
}
