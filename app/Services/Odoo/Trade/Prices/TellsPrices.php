<?php

namespace App\Services\Odoo\Trade\Prices;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradePriceRule;
use App\Models\Odoo\TradeQuestion;
use App\Models\Product;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Trade\Catalogue\Line;
use App\Services\Odoo\Trade\Catalogue\LinesOfAProduct;
use App\Services\Odoo\Trade\Catalogue\OdooTemplates;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\FieldMerge;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\Step;
use App\Services\Odoo\Trade\TellsInSteps;
use App\Services\Odoo\Trade\TradeDoor;
use DateTimeInterface;
use Generator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;

/** Tells Odoo what a customer pays for one piece: a line of the price list of the market for each variant, and one with days for a clearance. */
final class TellsPrices implements TellsOdoo
{
    use TellsInSteps;

    public const CHANGED = 'prices.changed';

    private const DOMAIN = OdooDomain::Prices;

    public function __construct(
        private readonly TradeDoor $door,
        private readonly PriceSource $source,
        private readonly MarketMoney $money,
        private readonly LinesOfAProduct $lines,
        private readonly TellsCatalogue $catalogue,
    ) {
    }

    public function domain(): OdooDomain
    {
        return self::DOMAIN;
    }

    public function hears(): array
    {
        return [self::CHANGED];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        $product = Product::withoutGlobalScopes()->find($event->of->id);
        $template = $this->door->links->remoteOf(scope: $scope, local: TellsCatalogue::ref($event->of->id), model: OdooTemplates::TEMPLATE);
        if ($product === null || $template === null || !$this->door->isOpen(scope: $scope, domain: self::DOMAIN) || !$this->door->tells(scope: $scope, domain: self::DOMAIN, field: 'product.price')
            || !$this->catalogue->isTold(scope: $scope, product: $product)) {
            return;
        }
        $isAList = $this->source->isKeptIn(scope: $scope, source: PriceSource::A_LIST);
        if (!$isAList && !$this->source->isKeptIn(scope: $scope, source: PriceSource::SALES_PRICE)) {
            return;
        }
        $currency = $isAList ? $this->source->currencyOfTheList($scope) : $this->currencyOfTheArticle(scope: $scope, template: $template);
        $refusal = $this->source->refusalOf(scope: $scope, currency: $currency)
            ?? ($this->source->sellsInOurUnit(scope: $scope, template: $template, shopUnit: (string) $product->unit, isDigital: $product->product_type === 'digital') ? null : 'it_is_sold_in_another_unit_there');
        $prices = $refusal === null ? $this->pricesOf(product: $product, currency: (string) $currency) : [];
        if ($refusal === null && !$isAList && count(array_unique(array_column($prices, 1))) > 1) {
            $refusal = 'variants_of_several_prices_need_a_price_list';
        }
        if ($refusal !== null) {
            $this->refuse(scope: $scope, product: $product, reason: $refusal);

            return;
        }
        yield from $isAList
            ? $this->tellTheList(scope: $scope, product: $product, prices: $prices, currency: (string) $currency)
            : $this->tellTheArticle(scope: $scope, product: $product, template: $template, prices: $prices);
    }

    /** @return list<array{0: Line, 1: string}> a product without a price yet has none to tell */
    private function pricesOf(Product $product, string $currency): array
    {
        $prices = [];
        foreach ($this->lines->of($product) ?? [] as $line) {
            $full = $this->money->shown(product: $product, stored: $line->price, currency: $currency);
            if ($full !== null && $full !== '0') {
                $prices[] = [$line, $this->money->afterItsDiscount(product: $product, price: $full, currency: $currency)];
            }
        }

        return $prices;
    }

    /** @param list<array{0: Line, 1: string}> $prices @return Generator<int, OdooWrite> */
    private function tellTheList(OdooScope $scope, Product $product, array $prices, string $currency): Generator
    {
        foreach ($prices as [$line, $price]) {
            $of = TellsCatalogue::ref(productId: $product->id, line: $line->key);
            $variant = $this->door->links->remoteOf(scope: $scope, local: $of, model: OdooTemplates::VARIANT);
            if ($variant === null) {
                continue;
            }
            $isDone = yield from $this->tellOne(scope: $scope, product: $product, line: $line, variant: $variant, price: $price);
            if (!$isDone) {
                return;
            }
            $full = (string) $this->money->shown(product: $product, stored: $line->price, currency: $currency);
            yield from $this->tellTheOffer(scope: $scope, product: $product, line: $line, variant: $variant, offer: $this->money->clearance(product: $product, price: $full, currency: $currency));
        }
    }

    /** @return Generator<int, OdooWrite, mixed, bool> */
    private function tellOne(OdooScope $scope, Product $product, Line $line, RemoteRef $variant, string $price): Generator
    {
        $of = TellsCatalogue::ref(productId: $product->id, line: $line->key);
        $rule = new LocalRef(type: 'price', id: (string) $product->id, line: $line->key);
        $remote = $this->door->links->remoteOf(scope: $scope, local: $rule, model: 'product.pricelist.item') ?? $this->lineOfTheList(scope: $scope, product: $product, line: $line);
        $record = $remote === null ? null : $this->door->odoo->one(scope: $scope, ref: $remote, fields: ['fixed_price']);
        if ($remote !== null && $record === null) {
            $this->refuse(scope: $scope, product: $product, reason: 'the_line_of_the_price_list_is_gone', line: $line->key);

            return true;
        }
        $merged = FieldMerge::into(
            here: ['price' => $record === null ? null : RemoteValue::amount(record: $record, field: 'fixed_price')],
            there: ['price' => $price],
            agreed: array_intersect_key($this->door->links->lastAgreed(scope: $scope, local: $of, model: OdooTemplates::VARIANT), $record === null ? [] : [TakesPrices::AGREED => true]),
            decides: $this->door->decides(scope: $scope, domain: self::DOMAIN, group: 'product', offers: 'shop', remote: $variant),
        );
        if ($merged->conflicts !== []) {
            $this->door->askAboutConflicts(scope: $scope, domain: self::DOMAIN, merged: $merged, offers: 'shop', remote: $variant, local: $of, label: trim($product->getRawOriginal('name') . ' ' . $line->key));
        }
        if ($merged->take !== []) {
            $same = ['pricelist_id' => $this->source->listOf($scope), 'product_id' => $variant->id, 'min_quantity' => 0, 'fixed_price' => $price];
            $remote = yield from $this->step(scope: $scope, step: $remote === null
                ? Step::create(
                    name: 'prices.create_rule', of: $rule,
                    values: $same + ['applied_on' => '0_product_variant', 'compute_price' => 'fixed'],
                    foundBy: [['pricelist_id', '=', $same['pricelist_id']], ['product_id', '=', $variant->id], ['min_quantity', '=', 0], ['date_start', '=', false], ['date_end', '=', false]],
                    sameWhen: $same,
                )
                : Step::change(name: 'prices.change_rule', of: $rule, on: $remote, values: ['fixed_price' => $price]));
            if ($remote === null) {
                return false;
            }
            $kept = $this->door->odoo->one(scope: $scope, ref: $remote, fields: ['fixed_price']);
            if ($kept === null || bccomp((string) RemoteValue::amount(record: $kept, field: 'fixed_price'), $price, 6) !== 0) {
                // A list with two decimals makes 1.255 dinars 1.26: the price is not the same there, and nobody agreed to it.
                $this->refuse(scope: $scope, product: $product, reason: 'odoo_keeps_prices_with_fewer_decimals', line: $line->key);

                return true;
            }
        }
        if ($remote !== null) {
            $this->door->agree(scope: $scope, local: $rule, remote: $remote, agreed: []);
        }
        $this->door->agree(scope: $scope, local: $of, remote: $variant, agreed: $merged->agreed);

        return true;
    }

    /** A line somebody wrote there by hand for this variant, without days, is the line we change. */
    private function lineOfTheList(OdooScope $scope, Product $product, Line $line): ?RemoteRef
    {
        $rule = TradePriceRule::where(['scope_id' => $scope->id, 'product_id' => $product->id, 'line' => $line->key, 'use' => TradePriceRule::USE_PRICE, 'pricelist_id' => $this->source->listOf($scope)])
            ->whereNull('starts_at')->whereNull('ends_at')->orderByDesc('remote_id')->first();

        return $rule === null ? null : new RemoteRef(model: 'product.pricelist.item', id: $rule->remote_id);
    }

    /** @param array{price: string, from: Carbon, until: Carbon}|null $offer @return Generator<int, OdooWrite> */
    private function tellTheOffer(OdooScope $scope, Product $product, Line $line, RemoteRef $variant, ?array $offer): Generator
    {
        if (!$this->door->tells(scope: $scope, domain: self::DOMAIN, field: 'product.offer')) {
            return;
        }
        $of = new LocalRef(type: 'offer', id: (string) $product->id, line: $line->key);
        $remote = $this->door->links->remoteOf(scope: $scope, local: $of, model: 'product.pricelist.item');
        $last = $remote === null ? [] : $this->door->links->lastAgreed(scope: $scope, local: $of, model: $remote->model);
        if ($offer === null) {
            // Taken away before its last day: it ends there now. One that ended by itself is left as it is.
            if ($remote !== null && ($last['until'] ?? '') > ($now = self::moment(Date::now()))
                && (yield from $this->step(scope: $scope, step: Step::change(name: 'prices.change_rule', of: $of, on: $remote, values: ['date_end' => $now]))) !== null) {
                $this->door->agree(scope: $scope, local: $of, remote: $remote, agreed: ['until' => $now]);
            }

            return;
        }
        $agreed = ['price' => $offer['price'], 'from' => self::moment($offer['from']), 'until' => self::moment($offer['until'])];
        if (array_intersect_key($last, $agreed) == $agreed) {
            return;
        }
        $values = ['fixed_price' => $agreed['price'], 'date_start' => $agreed['from'], 'date_end' => $agreed['until']];
        $same = ['pricelist_id' => $this->source->listOf($scope), 'product_id' => $variant->id] + $values;
        $remote = yield from $this->step(scope: $scope, step: $remote === null
            ? Step::create(
                name: 'prices.create_rule', of: $of,
                values: $same + ['applied_on' => '0_product_variant', 'compute_price' => 'fixed', 'min_quantity' => 0],
                foundBy: [['pricelist_id', '=', $same['pricelist_id']], ['product_id', '=', $variant->id], ['date_start', '=', $agreed['from']], ['date_end', '=', $agreed['until']]],
                sameWhen: $same,
            )
            : Step::change(name: 'prices.change_rule', of: $of, on: $remote, values: $values));
        if ($remote !== null) {
            $this->door->agree(scope: $scope, local: $of, remote: $remote, agreed: $agreed);
        }
    }

    /** @param list<array{0: Line, 1: string}> $prices @return Generator<int, OdooWrite> */
    private function tellTheArticle(OdooScope $scope, Product $product, RemoteRef $template, array $prices): Generator
    {
        $record = $prices === [] ? null : $this->door->odoo->one(scope: $scope, ref: $template, fields: ['list_price']);
        $of = TellsCatalogue::ref(productId: $product->id, line: $prices[0][0]->key ?? '');
        $variant = $this->door->links->remoteOf(scope: $scope, local: $of, model: OdooTemplates::VARIANT);
        if ($record === null || $variant === null) {
            return;
        }
        $merged = FieldMerge::into(
            here: ['price' => RemoteValue::amount(record: $record, field: 'list_price')],
            there: ['price' => $prices[0][1]],
            agreed: array_intersect_key($this->door->links->lastAgreed(scope: $scope, local: $of, model: OdooTemplates::VARIANT), [TakesPrices::AGREED => true]),
            decides: $this->door->decides(scope: $scope, domain: self::DOMAIN, group: 'product', offers: 'shop', remote: $variant),
        );
        if ($merged->conflicts !== []) {
            $this->door->askAboutConflicts(scope: $scope, domain: self::DOMAIN, merged: $merged, offers: 'shop', remote: $variant, local: $of, label: (string) $product->getRawOriginal('name'));

            return;
        }
        $isDone = $merged->take === []
            || (yield from $this->step(scope: $scope, step: Step::change(name: 'prices.change_sales_price', of: TellsCatalogue::ref($product->id), on: $template, values: ['list_price' => $prices[0][1]]))) !== null;
        if ($isDone && $merged->agreed !== []) {
            foreach ($prices as [$line]) {
                $ofTheLine = TellsCatalogue::ref(productId: $product->id, line: $line->key);
                $there = $this->door->links->remoteOf(scope: $scope, local: $ofTheLine, model: OdooTemplates::VARIANT);
                if ($there !== null) {
                    $this->door->agree(scope: $scope, local: $ofTheLine, remote: $there, agreed: $merged->agreed);
                }
            }
        }
    }

    private function currencyOfTheArticle(OdooScope $scope, RemoteRef $template): ?string
    {
        $record = $this->door->odoo->one(scope: $scope, ref: $template, fields: ['currency_id']);

        return $record === null ? null : RemoteValue::label(record: $record, field: 'currency_id');
    }

    private function refuse(OdooScope $scope, Product $product, string $reason, string $line = ''): void
    {
        $this->door->questions->ask(
            scope: $scope, domain: self::DOMAIN, kind: TradeQuestion::KIND_REFUSED, reason: $reason, local: new LocalRef(type: 'price', id: (string) $product->id, line: $line),
            label: trim($product->getRawOriginal('name') . ' ' . $line),
        );
    }

    private static function moment(DateTimeInterface $moment): string
    {
        return Carbon::instance($moment)->utc()->format('Y-m-d H:i:s');
    }
}
