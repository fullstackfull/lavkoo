<?php

namespace App\Services\Odoo\Trade\Prices;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\DigitalProductVariation;
use App\Models\Odoo\TradeQuestion;
use App\Models\Product;
use App\Models\ProductPriceChange;
use App\Services\Catalog\PriceInItsProductsMoney;
use App\Services\Marketplace\PriceChangeRecorder;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Trade\Catalogue\Line;
use App\Services\Odoo\Trade\Catalogue\LinesOfAProduct;
use App\Services\Odoo\Trade\Catalogue\OdooTemplates;
use App\Services\Odoo\Trade\Catalogue\TellsCatalogue;
use App\Services\Odoo\Trade\FieldMerge;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\TradeDoor;

/** Puts prices of Odoo on the lines of a product, each compared with the price both sides last agreed on. */
final readonly class TakesPrices
{
    /** The price both sides last held, kept with the link of the variant. */
    public const AGREED = 'price';

    public function __construct(private TradeDoor $door, private LinesOfAProduct $lines, private MarketMoney $money)
    {
    }

    /** @param array<string, string> $prices line => price, in the money of the market */
    public function plan(OdooScope $scope, Product $product, array $prices, string $currency): Plan
    {
        $take = $agree = $conflicts = [];
        $isEcho = true;
        foreach ($this->lines->of($product) ?? [] as $line) {
            $remote = isset($prices[$line->key]) ? $this->door->links->remoteOf(scope: $scope, local: TellsCatalogue::ref(productId: $product->id, line: $line->key), model: OdooTemplates::VARIANT) : null;
            if ($remote === null) {
                continue;
            }
            $full = $this->money->shown(product: $product, stored: $line->price, currency: $currency);
            $last = $this->door->links->lastAgreed(scope: $scope, local: TellsCatalogue::ref(productId: $product->id, line: $line->key), model: OdooTemplates::VARIANT);
            $merged = FieldMerge::into(
                here: ['price' => $full === null || $full === '0' ? null : $this->money->afterItsDiscount(product: $product, price: $full, currency: $currency)],
                there: ['price' => $this->money->rounded(amount: $prices[$line->key], currency: $currency)],
                agreed: array_intersect_key($last, [self::AGREED => true]),
                decides: $this->door->decides(scope: $scope, domain: OdooDomain::Prices, group: 'product', offers: 'odoo', remote: $remote),
            );
            $isEcho = $isEcho && $merged->agreed !== [] && ($last[self::AGREED] ?? null) === $merged->agreed['price'];
            if ($merged->take !== [] && $this->money->hasADiscount($product)) {
                // The price there is what a customer pays, and here a discount stands on the price: which of the two is to change is not for us to say.
                return new Plan(result: InboundResult::Refused, do: fn () => $this->door->questions->ask(
                    scope: $scope, domain: OdooDomain::Prices, kind: TradeQuestion::KIND_REFUSED, reason: 'a_discount_stands_on_it_here', remote: $remote,
                    label: trim($product->getRawOriginal('name') . ' ' . $line->key), details: ['odoo' => $merged->take['price']],
                ));
            }
            if ($merged->conflicts !== []) {
                $conflicts[] = [$line, $remote, $merged];
            }
            if ($merged->take !== []) {
                $take[$line->key] = $merged->take['price'];
            }
            if ($merged->agreed !== []) {
                $agree[$line->key] = [$remote, $merged->agreed['price']];
            }
        }

        return new Plan(
            result: match (true) {
                $conflicts !== [] => InboundResult::Conflict,
                $take !== [] => InboundResult::Updated,
                $agree === [] => InboundResult::Unchanged,
                default => $isEcho ? InboundResult::Echo : InboundResult::Unchanged,
            },
            do: function () use ($scope, $product, $take, $agree, $conflicts): void {
                if ($take !== []) {
                    $this->write(product: $product, prices: $take);
                }
                foreach ($agree as $line => [$remote, $price]) {
                    $this->door->agree(scope: $scope, local: TellsCatalogue::ref(productId: $product->id, line: (string) $line), remote: $remote, agreed: [self::AGREED => $price]);
                    $this->door->questions->close(scope: $scope, remote: $remote, kinds: [TradeQuestion::KIND_CONFLICT, TradeQuestion::KIND_REFUSED]);
                }
                foreach ($conflicts as [$line, $remote, $merged]) {
                    $this->door->askAboutConflicts(
                        scope: $scope, domain: OdooDomain::Prices, merged: $merged, offers: 'odoo', remote: $remote, local: TellsCatalogue::ref(productId: $product->id, line: $line->key),
                        label: trim($product->getRawOriginal('name') . ' ' . $line->key),
                    );
                }
            },
        );
    }

    /** @param array<string, string> $prices line => price */
    private function write(Product $product, array $prices): void
    {
        $stored = array_map(static fn (string $price): float => PriceInItsProductsMoney::stored(product: $product, typed: $price), $prices);
        PriceChangeRecorder::attributeTo(source: ProductPriceChange::SOURCE_IMPORT, reason: 'odoo', work: function () use ($product, $stored): void {
            if ($product->product_type === 'digital') {
                foreach ($stored as $line => $price) {
                    DigitalProductVariation::where(['product_id' => $product->id, 'variant_key' => $line])->first()?->update(['price' => $price]);
                }
            } elseif (!isset($stored[''])) {
                $product->variation = json_encode(array_map(
                    static fn (array $variant): array => isset($stored[$variant['type'] ?? '']) ? ['price' => $stored[$variant['type']]] + $variant : $variant,
                    LinesOfAProduct::list($product->variation),
                ));
            }
            // The figure a product shows before a variant is chosen is the price of the product itself, or the one all its variants share.
            $all = array_unique(array_map(static fn (Line $line): string => $line->price, $this->lines->of($product) ?? []));
            $product->unit_price = $stored[''] ?? (count($all) === 1 ? (float) reset($all) : $product->unit_price);
            $product->save();
        });
    }
}
