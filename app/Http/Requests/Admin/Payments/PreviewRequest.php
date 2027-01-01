<?php

namespace App\Http\Requests\Admin\Payments;

use App\Enums\Payments\PaymentChannel;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\Panel\MarketsOfTheShop;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody wants to see paid. What is not said is what the market has: its company, its currency, its own country. */
class PreviewRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'market' => ['nullable', 'string', 'max:16'],
            'company' => ['nullable', 'integer'],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'amount' => ['nullable', 'numeric', 'max:999999999999', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'channel' => ['nullable', Rule::enum(PaymentChannel::class)],
            'deliver_to' => ['nullable', 'string', 'size:2'],
            'of' => ['nullable', 'in:draft,in_force'],
        ];
    }

    public function market(): ?MarketCard
    {
        $markets = app(MarketsOfTheShop::class);

        return $this->filled('market') ? $markets->find(market: $this->validated('market')) : $markets->chosen(market: null);
    }

    public function isOfTheDraft(): bool
    {
        return $this->validated('of') !== 'in_force';
    }

    public function context(): PaymentContext
    {
        $market = $this->market();

        return new PaymentContext(
            market: $market->key,
            company: $this->filled('company') ? $this->integer('company') : $market->companyId,
            currency: $this->validated('currency') ?? $market->currency,
            amount: $this->validated('amount'),
            channel: $this->enum('channel', PaymentChannel::class) ?? PaymentChannel::WEB,
            deliverTo: $this->validated('deliver_to'),
        );
    }
}
