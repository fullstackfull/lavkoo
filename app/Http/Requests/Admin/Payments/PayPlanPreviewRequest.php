<?php

namespace App\Http\Requests\Admin\Payments;

use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody wants to see a plan under. */
class PayPlanPreviewRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'market' => ['nullable', 'string', Rule::in(array_keys(app(MarketsOfTheShop::class)->all()))],
            'product' => ['nullable', 'integer', 'min:1'],
            'variant' => ['nullable', 'string', 'max:191'],
            'quantity' => ['nullable', 'integer', 'between:1,100000'],
            'sale_price' => ['nullable', 'string', 'regex:/^\d{1,12}(\.\d{1,3})?$/', 'not_regex:/^0+(\.0+)?$/', 'numeric', 'max:999999999999'],
            'place' => ['nullable', Rule::in(PlanSettings::PLACES)],
            'language' => ['nullable', 'string', 'max:16'],
            'of' => ['nullable', 'in:draft,in_force'],
            'provider' => ['nullable', 'string', 'regex:/^[a-z0-9_:-]{1,64}$/'],
        ];
    }

    public function productId(): ?int
    {
        return $this->filled('product') ? $this->integer('product') : null;
    }

    public function quantity(): int
    {
        return max($this->integer('quantity'), 1);
    }

    public function place(): string
    {
        return $this->validated('place') ?? PriceShown::PRODUCT;
    }

    /** @return array<string, mixed> */
    public function chosen(): array
    {
        return ['variant' => $this->validated('variant'), 'quantity' => $this->quantity()];
    }

    /** @return array<string, mixed> what was asked, to ask the same again */
    public function asked(): array
    {
        return array_filter($this->validated(), static fn (mixed $value): bool => filled($value));
    }

    /** @return list<array<string, mixed>> those the shop speaks */
    public function languages(): array
    {
        return array_values(array_filter(webConfigList(name: 'language'), static fn (array $one): bool => (int) ($one['status'] ?? 0) === 1));
    }

    /** @return array<string, mixed> */
    public function language(): array
    {
        $languages = $this->languages();

        return collect($languages)->firstWhere('code', $this->validated('language')) ?? $languages[0] ?? ['code' => 'en', 'direction' => 'ltr'];
    }
}
