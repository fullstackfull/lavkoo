<?php

namespace App\Services\Payments\PayPlans\Desk;

use App\Models\Category;
use App\Models\Product;
use App\Models\Shop;
use App\Services\Payments\PayPlans\Data\PlanChange;
use App\Services\Payments\PayPlans\Data\WhoLends;

/** The settings of the plans as a person reads them. Each key stands here whole, so that a word nobody translated is found before. */
final class WordsOfThePlans
{
    public const THE_SHOP_ITSELF = 0;

    /** @return array{what: string, field: string, from: string, to: string} */
    public function of(PlanChange $change): array
    {
        return [
            'what' => $change->gateway === null ? translate('pay_plan_order_of_the_companies') : WhoLends::called(key: $change->gateway)->name(),
            'field' => $change->gateway === null ? '' : self::field(field: $change->field),
            'from' => $this->value(field: $change->field, value: $change->from),
            'to' => $this->value(field: $change->field, value: $change->to),
        ];
    }

    public static function field(string $field): string
    {
        return match ($field) {
            'product' => translate('pay_plan_under_the_price_of_a_product'),
            'cart' => translate('pay_plan_in_the_basket'),
            'min' => translate('pay_plan_from_an_amount_of'),
            'max' => translate('pay_plan_up_to_an_amount_of'),
            'from' => translate('from_day'),
            'until' => translate('until_day'),
            'offers' => translate('pay_plan_goods_on_offer'),
            'only.categories' => translate('pay_plan_only_these_categories'),
            'only.products' => translate('pay_plan_only_these_products'),
            'only.sellers' => translate('pay_plan_only_these_sellers'),
            'never.categories' => translate('pay_plan_never_these_categories'),
            'never.products' => translate('pay_plan_never_these_products'),
            'never.sellers' => translate('pay_plan_never_these_sellers'),
            default => $field,
        };
    }

    public static function offers(string $value): string
    {
        return match ($value) {
            'only' => translate('pay_plan_only_goods_on_offer'),
            'never' => translate('pay_plan_never_goods_on_offer'),
            default => translate('pay_plan_all_goods'),
        };
    }

    public static function refused(string $words): string
    {
        return match ($words) {
            'pay_plan_its_contract_demands_it_so_it_cannot_be_hidden' => translate('pay_plan_its_contract_demands_it_so_it_cannot_be_hidden'),
            'pay_plan_its_contract_demands_it_so_it_cannot_be_narrowed' => translate('pay_plan_its_contract_demands_it_so_it_cannot_be_narrowed'),
            default => translate('pay_plan_its_contract_demands_it_and_nobody_decided'),
        };
    }

    /**
     * @param list<int> $numbers
     * @return array<int, string> of those that are there
     */
    public function namesOf(string $list, array $numbers): array
    {
        if ($numbers === []) {
            return [];
        }

        return match ($list) {
            'categories' => Category::query()->whereIn('id', $numbers)->get()->pluck('name', 'id')->all(),
            'products' => Product::query()->whereIn('id', $numbers)->get()->pluck('name', 'id')->all(),
            default => (in_array(self::THE_SHOP_ITSELF, $numbers, true) ? [self::THE_SHOP_ITSELF => translate('the_shop_itself')] : [])
                + Shop::query()->where('author_type', '!=', 'admin')->whereIn('seller_id', $numbers)->pluck('name', 'seller_id')->all(),
        };
    }

    private function value(string $field, mixed $value): string
    {
        return match (true) {
            $field === 'order' => $value === [] ? translate('pay_plan_as_they_come') : sideBySide(array_map(static fn (string $one): string => WhoLends::called(key: $one)->name(), $value)),
            in_array($field, ['product', 'cart'], true) => match ($value) {
                true => translate('shown'),
                false => translate('hidden'),
                default => translate('pay_plan_nobody_decided'),
            },
            $field === 'offers' => self::offers(value: $value),
            is_array($value) => $value === [] ? '–' : $this->list(list: substr($field, strpos($field, '.') + 1), numbers: $value),
            default => filled($value) ? (string) $value : '–',
        };
    }

    /** @param list<int> $numbers */
    private function list(string $list, array $numbers): string
    {
        $names = $this->namesOf(list: $list, numbers: $numbers);

        return sideBySide(array_map(static fn (int $one): string => $names[$one] ?? '#' . $one, $numbers));
    }
}
