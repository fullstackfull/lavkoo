<?php

namespace App\Services\Odoo\Trade\Prices;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;

/** Where the prices of a scope are kept in Odoo, and whether they may be compared with ours at all. */
final readonly class PriceSource
{
    public const A_LIST = 'price_list';

    public const SALES_PRICE = 'sales_price';

    /** The only answer that opens prices: a person said that tax lies in the prices there as it does in ours. */
    private const TAX_AS_HERE = 'as_in_the_shop';

    public function __construct(private TradeDoor $door, private MarketMoney $money)
    {
    }

    public function isKeptIn(OdooScope $scope, string $source): bool
    {
        return $this->door->word(scope: $scope, domain: OdooDomain::Prices, setting: 'prices_are_in') === $source;
    }

    public function listOf(OdooScope $scope): ?int
    {
        return $this->door->number(scope: $scope, domain: OdooDomain::Prices, setting: 'price_list');
    }

    /** Why a price in `$currency` cannot stand beside ours; null where it can. */
    public function refusalOf(OdooScope $scope, ?string $currency): ?string
    {
        $ours = $this->money->currencyOf($scope);

        return match (true) {
            $this->door->word(scope: $scope, domain: OdooDomain::Prices, setting: 'tax_in_prices') !== self::TAX_AS_HERE => 'nobody_said_whether_tax_is_in_the_prices',
            $ours === null => 'the_market_has_no_currency_of_its_own',
            strtoupper((string) $currency) !== $ours => 'the_price_is_in_another_currency',
            default => null,
        };
    }

    public function currencyOfTheList(OdooScope $scope): ?string
    {
        $list = $this->listOf($scope);
        $record = $list === null ? null : $this->door->odoo->one(scope: $scope, ref: new RemoteRef(model: 'product.pricelist', id: $list), fields: ['currency_id', 'active']);

        return $record === null || !RemoteValue::yes(record: $record, field: 'active') ? null : RemoteValue::label(record: $record, field: 'currency_id');
    }

    /** A price for a dozen is no price for a piece: the unit the article is sold in there must be the one it is sold in here. */
    public function sellsInOurUnit(OdooScope $scope, RemoteRef $template, string $shopUnit, bool $isDigital): bool
    {
        if ($isDigital) {
            return true;
        }
        $record = $this->door->odoo->one(scope: $scope, ref: $template, fields: ['uom_id']);
        $ours = $this->door->links->remoteOf(scope: $scope, local: new LocalRef(type: 'unit', id: $shopUnit), model: 'uom.uom');

        return $record !== null && $ours !== null && RemoteValue::id(record: $record, field: 'uom_id') === $ours->id;
    }
}
