<?php

namespace Tests\Feature\Storefront;

use App\Services\Address\AddressSchema;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\ActivatesStorefront;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\SaudiLiteralScanner;

/**
 * The half of the Saudi-literals criterion that no scan of the source could ever show: **none of them reaches a non-Saudi order** (axis-M).
 *
 * `SaudiLiteralsAllowListTest` reads `app/`, `config/` and `Modules/` and holds the closed list of the 58 Saudi literals in 28 files, with
 * the category of each -- a row of a world list, not Saudi at all, a Saudi-only rule, a platform money default, the Saudi default of a
 * per-account setting. That is a guard over the CODE, and the card said so in its own words: "the second half of the criterion, that no
 * Saudi literal reaches a non-Saudi order, is a behaviour no scan can show and no test asserts it, so the criterion stays CODED".
 *
 * This is that behaviour. A Kuwaiti customer, at a Kuwaiti address, buys a product of the Kuwaiti shop through the real checkout route, and
 * then every value the platform STORED about that order is read back and searched for the three literals the scanner names -- `SAR`, `966`,
 * `SA`/`sa` -- and for the country's own name. Not a chosen list of columns: every column of the order and of its lines, so a Saudi default
 * leaking into a field nobody thought of is found by the same assertion.
 *
 * **The control is what makes the absence mean anything.** A search that finds nothing proves nothing until it is shown finding something,
 * so the same order is placed a second time with the storefront switches OFF -- which is the state every installation is in today -- and
 * the platform's own Saudi defaults then DO reach it. That is not a defect: a platform serving one country stores that country's currency,
 * and the whole design of this programme is that nothing changes until a market is switched on. What the two cases together say is that the
 * literals are reachable, and that a market of its own keeps them out.
 *
 * **What this does not claim.** One order, one market, one way to pay. It says nothing about the five other markets, about a cross-border
 * basket (where the SOURCE market really is Saudi Arabia and a Saudi literal belongs), or about what a report or an invoice renders. The
 * scanner's own limits stand too: it reads `app/`, `config/` and `Modules/`, so a literal in `resources/`, `routes/` or `database/` is
 * outside both halves of the criterion.
 */
class NoSaudiLiteralReachesAKuwaitiOrderTest extends ApiAddressTestCase
{
    use ActivatesStorefront;
    use ApprovesStorefrontTax;

    private const MARKET = 'KW';

    private const PLACE = '/api/v1/customer/order/place';

    /** @var array<string, object> loaded once per process: an older migration declares a NAMED class */
    private static array $migrations = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->runMarketMigrations();
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();
        app(LegalEntityRegistry::class)->flush();

        parent::tearDown();
    }

    private function migration(string $file): object
    {
        if (isset(self::$migrations[$file])) {
            return self::$migrations[$file];
        }

        $loaded = require database_path('migrations/' . $file);

        return self::$migrations[$file] = is_object($loaded)
            ? $loaded
            : new ('\\' . Str::studly(implode('_', array_slice(explode('_', basename($file, '.php')), 4))))();
    }

    private function runMarketMigrations(): void
    {
        foreach ([
            '2026_11_25_100000_add_storefront_country_to_products.php',
            '2026_11_26_100000_add_storefront_snapshot_to_orders_table.php',
            '2026_11_27_100000_create_legal_entities_table.php',
            '2026_11_27_100100_add_legal_entity_to_orders_table.php',
        ] as $file) {
            $this->migration($file)->up();
        }

        StorefrontCatalog::flush();
        app()->forgetInstance(OrderStorefrontSnapshot::class);
        app(LegalEntityRegistry::class)->flush();
    }

    /** The Kuwaiti shop, open and able to sell: its currency active, its tax decision approved, its lifecycle active, its company registered. */
    private function openTheKuwaitiShop(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.legal_entities.enabled' => true,
            'gcc.storefronts.legal_entities.required_to_sell' => false,
            'gcc.storefronts.countries.' . self::MARKET . '.active' => true,
            // The legal-text review of a market is its own criterion (I2-05) and is not what is under test here.
            'gcc.storefronts.legal.grandfathered' => [self::MARKET],
        ]);

        DB::table('currencies')->insertOrIgnore([
            ['id' => 3, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1],
        ]);
        cache()->forget('active_currency_list');

        $this->approveNoTaxFor(self::MARKET);
        $this->activateStorefrontFor(self::MARKET);

        DB::table('legal_entities')->insert([
            'country' => self::MARKET,
            'legal_name' => 'Lavkoo KW Trading Co.',
            'trade_name' => 'Lavkoo KW',
            'tax_registration_number' => 'TAX-KW-001',
            'commercial_registration_number' => 'CR-KW-777',
            'invoice_series_key' => 'INV-KW',
            'address' => '1 Example Street, Kuwait City',
            'status' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        StorefrontCatalog::flush();
        app(LegalEntityRegistry::class)->flush();
    }

    /**
     * A Kuwaiti customer buys a Kuwaiti product at a Kuwaiti address, through the real route.
     *
     * Every part of it is Kuwaiti on purpose: the phone's dialling code, the address's country, the product's market and the header the app
     * sends. An order with a Saudi address would carry Saudi values honestly, and would say nothing about the market.
     *
     * @param bool $marketsOn false places the same order on the platform of today, where the switches are off
     */
    private function aKuwaitiOrder(bool $marketsOn = true): void
    {
        if ($marketsOn) {
            $this->openTheKuwaitiShop();
        }

        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $customer = $this->makeCustomer(['phone' => '96550123456']);
        $address = DB::table('shipping_addresses')->insertGetId([
            'customer_id' => $customer->id, 'is_guest' => 0, 'contact_person_name' => 'Noura Al-Sabah', 'address_type' => 'home',
            'address' => 'Block 4, Salmiya', 'city' => 'Kuwait City', 'zip' => '15001', 'country' => 'Kuwait',
            'phone' => '96550123456', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('products')->insert([
            'id' => 1, 'name' => 'Paracetamol', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => 100, 'current_stock' => 10,
            StorefrontCatalog::COLUMN => self::MARKET,
        ]);
        DB::table('carts')->insert([
            'customer_id' => $customer->id, 'is_guest' => false, 'cart_group_id' => 'group-admin', 'product_id' => 1, 'quantity' => 1,
            'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->asCustomer($customer)
            ->withHeader('X-Storefront', self::MARKET)
            ->getJson(self::PLACE . '?address_id=' . $address . '&billing_address_id=' . $address)
            ->assertOk();

        $this->assertSame(1, DB::table('orders')->count(), 'the order was not placed, so nothing below is about an order');
    }

    /**
     * Every Saudi literal in what the platform stored about the order, by column. Every column of the order and of its lines; nothing
     * is excluded, because a Saudi default leaking into a field nobody thought of is the thing this looks for.
     *
     * @return array<string, string> "table.column" => the value that carries a Saudi literal
     */
    private function theSaudiLiteralsStoredOnTheOrder(): array
    {
        $found = [];

        foreach (['orders', 'order_details'] as $table) {
            foreach (DB::table($table)->get() as $row) {
                foreach ((array) $row as $column => $value) {
                    if ($value === null || is_bool($value)) {
                        continue;
                    }

                    if ($this->saudiLiteralsIn(value: (string) $value) !== []) {
                        $found[$table . '.' . $column] = (string) $value;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * The Saudi literals one STORED value carries, each matched the way that literal means something in a stored value.
     *
     * **A substring is not a literal, and CI proved it.** `orders.order_group_id` is `rand(1000, 9999) . '-' . Str::random(5) . '-' .
     * time()` (`OrderManager::generateUniqueOrderID()`), and 19 of the 9000 possible prefixes carry the digits 966 -- the ten of the
     * form `966X` and the nine of the form `X966` -- so about one checkout in 474 minted a "Saudi dialling code" that was a random
     * number. Run 737's `Storefront tests, MariaDB 11.4.2` job failed on exactly that: `orders.order_group_id` was
     * `9966-bkJmw-1796389904`. A timestamp can carry them too, and `Str::random(5)` can spell the riyal.
     *
     * So each literal is matched AS ITSELF:
     *  - the DIALLING CODE as a dialling code: `966` with no digit before it, either standing alone (`966`, `+966-50...`, `00966 50...`)
     *    or followed by a subscriber number of eight or nine digits (`966501234567`);
     *  - the RIYAL as a currency code, with no LETTER either side, so `SAR`, `"sar"`, `100 SAR` and `SAR100.00` are all found while
     *    `9966-sArqx-...` is not;
     *  - the COUNTRY CODE as a whole word, which it already was, because `SA` inside `Salmiya` is a street and not a market;
     *  - the country's NAME anywhere, which five random alphanumerics will spell about once in a billion orders.
     *
     * **The two limits of that, named rather than hidden.** A riyal run together with letters on both sides (`XSARX`) is not found, and
     * a random string that spells `sar` with a digit after it (`-sar12-`) is still called a riyal -- about five in a million orders,
     * against the one in 474 this replaces. Narrowing a search is how a search goes quietly blind, so
     * `test_the_scan_knows_a_dialling_code_from_a_random_number` pins the verdict on both sides: every shape a real leak takes is still
     * found, and the identifier that failed CI is not.
     *
     * @return list<string> the literals this value carries
     */
    private function saudiLiteralsIn(string $value): array
    {
        $patterns = [
            SaudiLiteralScanner::RIYAL => '/(?<![A-Za-z])' . preg_quote(SaudiLiteralScanner::RIYAL, '/') . '(?![A-Za-z])/i',
            SaudiLiteralScanner::DIALLING_CODE => '/(?<!\d)(?:\+|00)?' . preg_quote(SaudiLiteralScanner::DIALLING_CODE, '/') . '(?:(?!\d)|\d{8,9}(?!\d))/',
            'Saudi' => '/Saudi/i',
        ];

        foreach (SaudiLiteralScanner::COUNTRY_CODES as $code) {
            $patterns[$code] = '/\b' . preg_quote($code, '/') . '\b/';
        }

        $carried = [];

        foreach ($patterns as $literal => $pattern) {
            if (preg_match($pattern, $value) === 1) {
                $carried[] = (string) $literal;
            }
        }

        return $carried;
    }

    // ---- the market's own order carries none of them -----------------------------------------------------------

    /**
     * The scan's own verdicts, because narrowing a search is how a search goes quietly blind.
     *
     * The left column is every shape a real leak takes in a stored value; the right is what a generated identifier looks like, with the
     * value that actually failed CI run 737 among them. Neither list is about an order: it asks the matcher directly, so a change to it
     * that blinded the scan would be red here rather than silently green over there.
     */
    public function test_the_scan_knows_a_dialling_code_from_a_random_number(): void
    {
        $leaks = [
            ['966', 'the dialling code on its own'],
            ['+966501234567', 'a Saudi number in international form'],
            ['00966 50 123 4567', 'a Saudi number with the trunk prefix and spaces'],
            ['966501234567', 'a Saudi number with no separators at all'],
            ['SAR', 'the riyal as a currency code'],
            ['{"currency":"sar"}', 'the riyal in a stored payload, lower case'],
            ['SAR100.00', 'the riyal in front of an amount'],
            ['100 SAR', 'the riyal after an amount'],
            ['SA', 'the country code'],
            ['Saudi Arabia', 'the country by name'],
        ];

        $generatedIdentifiers = [
            ['9966-bkJmw-1796389904', 'the order group id that failed CI run 737'],
            ['1966-abcde-1796389904', 'the other shape of prefix that carries those digits'],
            ['19660', 'the digits with a digit on each side'],
            ['9966-sArqx-1796389904', 'a group id whose random part spells the riyal between letters'],
            ['Salmiya, Block 10', 'a Kuwaiti street, which is not a market'],
        ];

        foreach ($leaks as [$value, $what]) {
            $this->assertNotSame([], $this->saudiLiteralsIn(value: $value), "a real leak went unseen: {$what}");
        }

        foreach ($generatedIdentifiers as [$value, $what]) {
            $this->assertSame([], $this->saudiLiteralsIn(value: $value), "the scan called this a Saudi literal: {$what}");
        }
    }

    public function test_nothing_stored_about_a_kuwaiti_order_carries_a_saudi_literal(): void
    {
        $this->aKuwaitiOrder();

        $this->assertSame(
            [],
            $this->theSaudiLiteralsStoredOnTheOrder(),
            'a Saudi literal reached a Kuwaiti order: the column and the value are named above',
        );
    }

    /** And what it carries INSTEAD, named, so the case above is not passing on an order with nothing on it at all. */
    public function test_it_carries_the_kuwaiti_market_its_money_and_its_company(): void
    {
        $this->aKuwaitiOrder();

        $order = DB::table('orders')->first();

        $this->assertSame(self::MARKET, $order->storefront_country);
        $this->assertSame('KWD', $order->currency_code);
        $this->assertSame(
            'Lavkoo KW Trading Co.',
            DB::table('legal_entities')->where('id', $order->legal_entity_id)->value('legal_name'),
            'the order was invoiced by a company that is not the market\'s',
        );
    }

    /** The scan reads every column there is, not a list somebody chose: a default leaking into a field nobody thought of is still found. */
    public function test_the_scan_reads_every_column_of_the_order_and_its_lines(): void
    {
        $this->aKuwaitiOrder();

        $columns = count((array) DB::table('orders')->first());

        $this->assertGreaterThan(
            40,
            $columns,
            'the order has almost no columns, so the scan above is reading almost nothing',
        );
        $this->assertGreaterThan(0, DB::table('order_details')->count(), 'and the lines are read too');
    }

    // ---- the control: the same scan DOES find them where they are ---------------------------------------------

    /**
     * On the platform of today -- switches off, one country -- the same order carries the platform's own Saudi defaults.
     *
     * This is not a defect and it is the point: a shop serving one country stores that country's money, and the whole design of this
     * programme is that nothing moves until a market is switched on. What the two cases together say is that these literals ARE reachable
     * by this scan, and that giving the market its own currency, company and country is what keeps them out.
     *
     * The column it reaches is named rather than counted: `orders.bring_change_amount_currency`, which is the currency the order was priced
     * in. On the Kuwaiti order that column reads `KWD`, which is the whole difference the market makes.
     */
    public function test_with_the_switches_off_the_same_order_does_carry_the_platforms_saudi_defaults(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => '1']);
        DB::table('currencies')->updateOrInsert(['id' => 1], ['name' => 'Saudi Riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        cache()->forget('active_currency_list');
        clearWebConfigCacheKeys();

        $this->aKuwaitiOrder(marketsOn: false);

        $this->assertSame(
            ['orders.bring_change_amount_currency' => 'SAR'],
            $this->theSaudiLiteralsStoredOnTheOrder(),
            'the scan found no Saudi literal even on a platform whose default currency IS the riyal, so it is not a scan that can find one '
            . 'and the case above proves nothing',
        );
    }
}
