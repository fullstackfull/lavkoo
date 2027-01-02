<?php

namespace App\Http\Requests\Admin\Payments;

use App\Services\Payments\Panel\MarketsOfTheShop;
use Illuminate\Foundation\Http\FormRequest;

class StopRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'market' => ['nullable', 'string', static fn (string $name, mixed $value, callable $fail) => app(MarketsOfTheShop::class)->find(market: (string) $value) !== null ?: $fail(translate('this_market_is_not_one_of_yours'))],
            'version' => [$this->isMethod('post') ? 'required' : 'nullable', 'integer'],
            'words' => ['nullable', 'string', 'max:190'],
        ];
    }

    /** The one market it is stopped in, or null for every market of the shop. */
    public function market(): ?string
    {
        return $this->validated('market');
    }
}
