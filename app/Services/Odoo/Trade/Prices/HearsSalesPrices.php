<?php

namespace App\Services\Odoo\Trade\Prices;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Models\Product;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\Catalogue\OdooTemplates;
use App\Services\Odoo\Trade\HearsByPlan;
use App\Services\Odoo\Trade\Plan;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;

/** Hears the sales price of an article, for a company that keeps no list: one price, in the currency of the company, so good for one market only. */
final class HearsSalesPrices extends HearsByPlan
{
    public function __construct(TradeDoor $door, private readonly PriceSource $source, private readonly TakesPrices $takes, private readonly MarketMoney $money)
    {
        parent::__construct(door: $door);
    }

    public function domain(): OdooDomain
    {
        return OdooDomain::Prices;
    }

    public function model(): string
    {
        return OdooTemplates::VARIANT;
    }

    public function fields(OdooScope $scope): array
    {
        return ['display_name', 'lst_price', 'currency_id', 'product_tmpl_id', 'company_id'];
    }

    public function alsoChangesWith(): array
    {
        return ['product.template:product_variant_ids'];
    }

    protected function plan(OdooScope $scope, RemoteRecord $record): Plan
    {
        $local = $this->source->isKeptIn(scope: $scope, source: PriceSource::SALES_PRICE) && $this->door->hears(scope: $scope, domain: $this->domain(), field: 'product.price')
            ? $this->door->links->localOf(scope: $scope, remote: $record->ref, type: 'product') : null;
        $product = $local === null ? null : Product::withoutGlobalScopes()->lockForUpdate()->find($local->id);
        if ($product === null) {
            return Plan::nothing(InboundResult::OutOfScope);
        }
        $currency = RemoteValue::label(record: $record, field: 'currency_id');
        $price = RemoteValue::amount(record: $record, field: 'lst_price');
        $template = $this->door->links->remoteOf(scope: $scope, local: new LocalRef(type: 'product', id: (string) $product->id), model: OdooTemplates::TEMPLATE);
        $refusal = $this->source->refusalOf(scope: $scope, currency: $currency) ?? match (true) {
            $price === null || bccomp($price, '0', 6) !== 1 => 'a_price_of_nothing',
            !$this->money->canSay(amount: $price, currency: (string) $currency) => 'finer_than_the_coins_of_the_currency',
            $template === null || !$this->source->sellsInOurUnit(scope: $scope, template: $template, shopUnit: (string) $product->unit, isDigital: $product->product_type === 'digital') => 'it_is_sold_in_another_unit_there',
            default => null,
        };

        return $refusal === null
            ? $this->takes->plan(scope: $scope, product: $product, prices: [$local->line => $price], currency: strtoupper((string) $currency))
            : $this->refuse(scope: $scope, record: $record, reason: $refusal, label: RemoteValue::text(record: $record, field: 'display_name') ?? '', details: ['currency' => $currency]);
    }
}
