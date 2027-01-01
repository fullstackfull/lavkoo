<?php

namespace App\Services\Odoo\Trade\Prices;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradePriceRule;
use App\Models\Product;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\Catalogue\LinesOfAProduct;
use App\Services\Odoo\Trade\Catalogue\OdooTemplates;
use App\Services\Odoo\Trade\HearsByPlan;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;

/**
 * Hears the lines of the one price list that is this market's. A fixed price for one piece is the price while its days last; a price from a quantity on is kept for the wholesale; a
 * percentage, a formula or a rule over many articles is kept and named, and no price is worked out from it here.
 */
final class HearsPriceRules extends HearsByPlan
{
    private const OF_A_VARIANT = '0_product_variant';

    private const OF_AN_ARTICLE = '1_product';

    public function __construct(
        TradeDoor $door,
        private readonly PriceSource $source,
        private readonly PriceRules $rules,
        private readonly TakesPrices $takes,
        private readonly LinesOfAProduct $lines,
        private readonly MarketMoney $money,
    ) {
        parent::__construct(door: $door);
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Prices;
    }

    public function model(): string
    {
        return 'product.pricelist.item';
    }

    public function fields(OdooScope $scope): array
    {
        return ['pricelist_id', 'applied_on', 'product_tmpl_id', 'product_id', 'min_quantity', 'date_start', 'date_end', 'compute_price', 'fixed_price', 'currency_id', 'company_id'];
    }

    public function where(OdooScope $scope): array
    {
        return [['pricelist_id', '=', $this->source->listOf($scope) ?? 0]];
    }

    protected function plan(OdooScope $scope, RemoteRecord $record): Plan
    {
        if (!$this->source->isKeptIn(scope: $scope, source: PriceSource::A_LIST) || RemoteValue::id(record: $record, field: 'pricelist_id') !== $this->source->listOf($scope)
            || !$this->door->hears(scope: $scope, domain: $this->domain(), field: 'product.price')) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $currency = RemoteValue::label(record: $record, field: 'currency_id');
        $refusal = $this->source->refusalOf(scope: $scope, currency: $currency);
        if ($refusal !== null) {
            return $this->refuse(scope: $scope, record: $record, reason: $refusal, label: $this->labelOf($record), details: ['currency' => $currency]);
        }
        [$local, $isWhole] = $this->articleOf(scope: $scope, record: $record);
        if ($isWhole && $local === null) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $product = $local === null ? null : Product::withoutGlobalScopes()->lockForUpdate()->find($local->id);
        $rule = $this->read(scope: $scope, record: $record, product: $product, local: $local, currency: strtoupper((string) $currency));
        $isNew = !$rule->exists;
        $isNews = $isNew || $rule->isDirty();
        if ($product === null || $rule->use === TradePriceRule::USE_NONE) {
            $refused = $this->refuse(scope: $scope, record: $record, reason: (string) $rule->reason, label: $this->labelOf($record));

            return new Plan(result: $refused->result, do: function () use ($rule, $refused): void {
                $rule->save();
                ($refused->do)();
            });
        }
        $others = $this->rules->of(scope: $scope, productId: $product->id)->reject(static fn (TradePriceRule $other): bool => $other->remote_id === $record->ref->id);
        $prices = $this->pricesNow(product: $product, rules: [...$others, $rule]);
        if ($prices === [] && $this->endedWithNothingAfterIt(scope: $scope, product: $product, rule: $rule)) {
            return $this->refuse(scope: $scope, record: $record, reason: 'the_offer_ended_and_no_line_says_the_price', label: $this->labelOf($record));
        }
        $plan = $this->takes->plan(scope: $scope, product: $product, prices: $prices, currency: $rule->currency);

        return new Plan(
            result: $plan->result === InboundResult::Unchanged && $isNews ? ($isNew ? InboundResult::Created : InboundResult::Updated) : $plan->result,
            do: function () use ($scope, $record, $rule, $plan): void {
                $rule->save();
                ($plan->do)();
                $this->door->questions->close(scope: $scope, remote: $record->ref);
            },
        );
    }

    /** @param iterable<TradePriceRule> $rules @return array<string, string> */
    private function pricesNow(Product $product, iterable $rules): array
    {
        $prices = [];
        foreach ($this->lines->of($product) ?? [] as $line) {
            $price = PriceRules::inForce(rules: $rules, line: $line->key, at: Date::now());
            if ($price !== null) {
                $prices[$line->key] = $price;
            }
        }

        return $prices;
    }

    /** The shop still sells at the price of an offer that is over, and the list names no other: it is not ours to invent one. */
    private function endedWithNothingAfterIt(OdooScope $scope, Product $product, TradePriceRule $rule): bool
    {
        if ($rule->ends_at === null || $rule->ends_at->isFuture() || $rule->use !== TradePriceRule::USE_PRICE) {
            return false;
        }
        foreach ($this->lines->of($product) ?? [] as $line) {
            $agreed = $this->door->links->lastAgreed(scope: $scope, local: new LocalRef(type: 'product', id: (string) $product->id, line: $line->key), model: OdooTemplates::VARIANT)[TakesPrices::AGREED] ?? null;
            if ($agreed !== null && bccomp((string) $agreed, (string) $rule->price, 6) === 0) {
                return true;
            }
        }

        return false;
    }

    /** @return array{0: LocalRef|null, 1: bool} our product, and whether the rule is of one article at all */
    private function articleOf(OdooScope $scope, RemoteRecord $record): array
    {
        [$model, $field] = match (RemoteValue::text(record: $record, field: 'applied_on')) {
            self::OF_A_VARIANT => [OdooTemplates::VARIANT, 'product_id'],
            self::OF_AN_ARTICLE => [OdooTemplates::TEMPLATE, 'product_tmpl_id'],
            default => [null, null],
        };
        $id = $field === null ? null : RemoteValue::id(record: $record, field: $field);

        return $id === null ? [null, false] : [$this->door->links->localOf(scope: $scope, remote: new RemoteRef(model: $model, id: $id), type: 'product'), true];
    }

    private function read(OdooScope $scope, RemoteRecord $record, ?Product $product, ?LocalRef $local, string $currency): TradePriceRule
    {
        $quantity = RemoteValue::amount(record: $record, field: 'min_quantity') ?? '0';
        $price = RemoteValue::text(record: $record, field: 'compute_price') === 'fixed' ? RemoteValue::amount(record: $record, field: 'fixed_price') : null;
        $template = $product === null ? null : $this->door->links->remoteOf(scope: $scope, local: new LocalRef(type: 'product', id: (string) $product->id), model: OdooTemplates::TEMPLATE);
        $why = match (true) {
            $product === null => 'a_rule_over_many_articles',
            $price === null => 'a_price_that_is_worked_out_in_odoo',
            bccomp($price, '0', 6) !== 1 => 'a_price_of_nothing',
            !$this->money->canSay(amount: $price, currency: $currency) => 'finer_than_the_coins_of_the_currency',
            $template === null || !$this->source->sellsInOurUnit(scope: $scope, template: $template, shopUnit: (string) $product->unit, isDigital: $product->product_type === 'digital') => 'it_is_sold_in_another_unit_there',
            default => null,
        };

        return TradePriceRule::firstOrNew(['scope_id' => $scope->id, 'remote_id' => $record->ref->id])->fill([
            'pricelist_id' => RemoteValue::id(record: $record, field: 'pricelist_id'),
            'storefront_country' => $scope->storefrontCountry,
            'currency' => $currency,
            'product_id' => $product?->id,
            'line' => RemoteValue::text(record: $record, field: 'applied_on') === self::OF_A_VARIANT ? $local?->line : null,
            'from_quantity' => bcadd($quantity, '0', 6),
            'starts_at' => $this->moment(record: $record, field: 'date_start'),
            'ends_at' => $this->moment(record: $record, field: 'date_end'),
            'price' => $price === null ? null : bcadd($price, '0', 6),
            'use' => $why !== null ? TradePriceRule::USE_NONE : (bccomp($quantity, '1', 6) === 1 ? TradePriceRule::USE_QUANTITY : TradePriceRule::USE_PRICE),
            'reason' => $why,
        ]);
    }

    /** Odoo writes its moments in UTC and does not say so. */
    private function moment(RemoteRecord $record, string $field): ?Carbon
    {
        $moment = RemoteValue::text(record: $record, field: $field);

        return $moment === null ? null : Carbon::parse($moment, 'UTC')->setTimezone((string) config('app.timezone'));
    }

    private function labelOf(RemoteRecord $record): string
    {
        return RemoteValue::label(record: $record, field: 'product_id') ?? RemoteValue::label(record: $record, field: 'product_tmpl_id') ?? RemoteValue::label(record: $record, field: 'pricelist_id') ?? '';
    }
}
