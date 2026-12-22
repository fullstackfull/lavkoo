<?php

namespace Tests\Support;

use App\Models\ExternalOrderMapping;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\OrderMarketReading;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Marketplace orders of a market beside the default one, for a test that stands on {@see BuildsDispatchWorld}: the columns an order says its market,
 * its currency and its selling company in and a product its market, each from the migration that adds them, and an order of Kuwait and one of the
 * Emirates, each with its account, its goods, its money and its buyer.
 */
trait BuildsMarketplaceOrdersOfAMarket
{
    use BuildsLegalEntityWorld;

    protected const KUWAITI_NUMBER = '51234567';

    /** Three decimals, so that an amount rounded to the riyal's two is seen. */
    protected const KUWAITI_TOTAL = '12.345';

    protected const EMIRATI_NUMBER = '0501234567';

    protected const EMIRATI_TOTAL = '150.50';

    protected function ordersHaveColumnsForWhoSoldThem(): void
    {
        $this->ordersCanRecordTheirMarket();
        (require database_path('migrations/2026_11_27_100000_add_order_currency_to_order_money_rows.php'))->up();
        $this->runLegalEntityMigrations();
        $this->runStorefrontCountryMigration();
        StorefrontCatalog::flush();
    }

    /** The markets as they are once each one trades in its own money, in the platform's single-currency Saudi store. */
    protected function marketsTradeInTheirOwnMoney(): void
    {
        DB::table('currencies')->insert([
            ['id' => 4, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 0.307, 'status' => 1],
            ['id' => 3, 'name' => 'UAE Dirham', 'code' => 'AED', 'symbol' => 'AED', 'exchange_rate' => 3.6725, 'status' => 1],
        ]);
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.AE.active' => true,
        ]);
        $this->forgetTheSettingsReadSoFar();
    }

    protected function forgetTheSettingsReadSoFar(): void
    {
        Cache::forget('active_currency_list');
        clearWebConfigCacheKeys();
    }

    protected function marketplaceOrdersSayWhoSoldThem(bool $on = true): void
    {
        config(['gcc.sales_channels.dispatch.stamp_market' => $on]);
    }

    protected function theAccountSellsIn(?string $market): void
    {
        $this->account->forceFill(['settings' => ['storefront_code' => (string) $market] + (array) $this->account->settings])->save();
        $this->account->refresh();
    }

    protected function theGoodsAreOfTheCatalogueOf(string $market): void
    {
        DB::table('products')->where('id', 10)->update([StorefrontCatalog::COLUMN => $market]);
    }

    /** One unit of a Kuwaiti product, sold for 12.345 dinars through an account that sells in Kuwait to a buyer who lives there. */
    protected function placedInKuwait(array $overrides = [], string $orderId = '10234567890', string $package = '3012345678'): ExternalOrderMapping
    {
        $this->theBuyerLivesInKuwait();

        return $this->placedThroughAnAccountOf('KW', $overrides + $this->oneUnitFor(self::KUWAITI_TOTAL) + [
            'currency' => 'KWD', 'destination' => ['city' => 'Salmiya', 'country' => 'KW'],
        ], $orderId, $package);
    }

    /** One unit of an Emirati product, sold for 150.50 dirhams through an account that sells in the Emirates to a buyer in Dubai. */
    protected function placedInTheEmirates(): ExternalOrderMapping
    {
        $this->recipientAnswers(['shipmentAddress' => [
            'fullName' => self::NAME, 'address1' => self::STREET, 'address2' => '',
            'city' => 'Dubai', 'stateName' => 'Dubai', 'countryCode' => 'AE', 'phone' => '+971 50 123 4567',
        ]]);

        return $this->placedThroughAnAccountOf('AE', $this->oneUnitFor(self::EMIRATI_TOTAL) + [
            'currency' => 'AED', 'destination' => ['city' => 'Dubai', 'country' => 'AE'],
        ]);
    }

    /** @param array<string, mixed> $order */
    private function placedThroughAnAccountOf(
        string $market,
        array $order,
        string $orderId = '10234567890',
        string $package = '3012345678',
    ): ExternalOrderMapping {
        $this->theAccountSellsIn($market);
        $this->theGoodsAreOfTheCatalogueOf($market);

        return $this->placed($order, $orderId, $package);
    }

    /** @return array<string, mixed> */
    private function oneUnitFor(string $price): array
    {
        return ['lines' => [$this->remoteLine('L1', 'SKU-1', 'SKU-1', 1, $price)], 'itemsTotal' => Money::of($price), 'orderTotal' => Money::of($price)];
    }

    /** The order every dispatch test places, after one of another market: the account, its goods and its buyer are Saudi Arabia's again. */
    protected function placedInSaudiArabia(): ExternalOrderMapping
    {
        $this->theAccountSellsIn('SA');
        $this->theGoodsAreOfTheCatalogueOf('SA');
        $this->recipientAnswers();

        return $this->placed(orderId: '10234567891', package: '3012345679');
    }

    protected function theBuyerLivesInKuwait(string $phone = '+965 5123 4567'): void
    {
        $this->recipientAnswers(['shipmentAddress' => [
            'fullName' => self::NAME, 'address1' => 'Block 5, Street 12', 'address2' => '',
            'city' => 'Salmiya', 'stateName' => 'Hawalli', 'countryCode' => 'KW', 'phone' => $phone,
        ]]);
    }

    /**
     * What the order row itself says about who sold it. The rate is read as a number, not as an engine's own spelling of one: `decimal(20,8)` comes
     * back as '1.00000000' from MySQL and MariaDB and as '1' from SQLite.
     *
     * @return array{market: ?string, currency: ?string, rate: ?float, company: ?string}
     */
    protected function whatTheOrderSays(int|string $orderId): array
    {
        $order = DB::table('orders')->where('id', $orderId)->first();

        return [
            'market' => $order->storefront_country,
            'currency' => $order->currency_code,
            'rate' => $order->currency_rate === null ? null : (float) $order->currency_rate,
            'company' => $order->legal_entity_id === null ? null : DB::table('legal_entities')->where('id', $order->legal_entity_id)->value('trade_name'),
        ];
    }

    /** @return array{sold_in_market: string, sold_in_currency: string|null, selling_company: string|null} what every screen and document reads off the order */
    protected function howTheOrderIsRead(int|string $orderId): array
    {
        return app(OrderMarketReading::class)->of(DB::table('orders')->where('id', $orderId)->first());
    }
}
