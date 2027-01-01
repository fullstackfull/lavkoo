<?php

namespace App\Http\Requests\Admin\Payments;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Services\Payments\Panel\MarketsOfTheShop;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Desk\WordsOfThePlans;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The two places of a gateway's plan and the conditions that narrow it. A number that names nothing and an amount without a coin are refused, never dropped. */
class PayPlanSettingsRequest extends FormRequest
{
    private const MOST_NUMBERS = 500;

    private const AMOUNT = 'regex:/^\d{1,15}(\.\d{1,6})?$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'market' => ['required', 'string', Rule::in(array_keys(app(MarketsOfTheShop::class)->all()))],
            'product' => ['required', 'boolean'],
            'cart' => ['required', 'boolean'],
            'min' => ['nullable', 'string', self::AMOUNT, 'numeric', 'max:999999999999999'],
            'max' => ['nullable', 'string', self::AMOUNT, 'numeric', 'max:999999999999999'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'offers' => ['required', Rule::in(PlanSettings::OFFERS)],
        ];
        foreach (['only', 'never'] as $side) {
            $rules["$side.categories"] = ['nullable', 'array', 'max:' . self::MOST_NUMBERS];
            $rules["$side.categories.*"] = ['integer'];
            $rules["$side.products"] = $rules["$side.sellers"] = ['nullable', 'string', 'max:4000', 'regex:/^[\d\s,،]*$/u'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $places = app(MarketsOfTheShop::class)->find(market: $this->input('market'))?->places ?? 0;
            foreach (array_filter(['min', 'max'], fn (string $limit): bool => $this->filled($limit)) as $limit) {
                if (BigDecimal::of($this->input($limit))->strippedOfTrailingZeros()->getScale() > $places) {
                    $validator->errors()->add($limit, translate('this_currency_has_no_coin_that_small'));
                }
            }
            if ($this->filled('min') && $this->filled('max') && BigDecimal::of($this->input('min'))->isGreaterThan($this->input('max'))) {
                $validator->errors()->add('max', translate('the_most_is_less_than_the_least'));
            }
            foreach (['only', 'never'] as $side) {
                foreach (PlanSettings::LISTS as $list) {
                    $unknown = $this->unknownOf(list: $list, numbers: $this->numbersOf(side: $side, list: $list));
                    if ($unknown !== []) {
                        $validator->errors()->add("$side.$list", WordsOfThePlans::field("$side.$list") . ': ' . translate('pay_plan_these_numbers_are_not_there') . ' ' . implode(' ', $unknown));
                    }
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function says(): array
    {
        $says = [
            'product' => $this->boolean('product'),
            'cart' => $this->boolean('cart'),
            'min' => $this->validated('min'),
            'max' => $this->validated('max'),
            'from' => $this->validated('from'),
            'until' => $this->validated('until'),
            'offers' => $this->validated('offers'),
        ];
        foreach (['only', 'never'] as $side) {
            foreach (PlanSettings::LISTS as $list) {
                $says[$side][$list] = $this->numbersOf(side: $side, list: $list);
            }
        }

        return $says;
    }

    /** @return list<int> */
    private function numbersOf(string $side, string $list): array
    {
        $written = $this->input("$side.$list");
        $parts = is_array($written) ? $written : preg_split('/[\s,،]+/u', (string) $written, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_map(intval(...), array_slice($parts, 0, self::MOST_NUMBERS))));
    }

    /**
     * @param list<int> $numbers
     * @return list<int>
     */
    private function unknownOf(string $list, array $numbers): array
    {
        if ($numbers === []) {
            return [];
        }
        $known = match ($list) {
            'categories' => Category::query()->whereIn('id', $numbers)->pluck('id')->all(),
            'products' => Product::query()->whereIn('id', $numbers)->pluck('id')->all(),
            default => [WordsOfThePlans::THE_SHOP_ITSELF, ...Seller::query()->whereIn('id', $numbers)->pluck('id')->all()],
        };

        return array_values(array_diff($numbers, array_map(intval(...), $known)));
    }
}
