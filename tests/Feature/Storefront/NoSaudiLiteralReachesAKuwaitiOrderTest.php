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
    /**
     * The two order group ids that have actually failed CI, each a `rand(1000, 9999)` prefix that met 966 the other way round.
     *
     * `9966-bkJmw-1796389904` failed on MariaDB 11.4.2 and MySQL 8 with 966 as the TAIL of its four random digits, and was fixed by
     * requiring a run to BEGIN with the dialling code. `9667-NTeo6-1797085156` then failed on MySQL 8 in run 48980058396 by beginning
     * with it. Both are the same mistake read twice: four digits are not a telephone number.
     */
    private const IDS_THAT_FAILED_CI = ['9966-bkJmw-1796389904', '9667-NTeo6-1797085156'];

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
     * Every Saudi literal in what the platform stored about the order, by column.
     *
     * The literals are the scanner's own -- the riyal, the dialling code, the two spellings of the country code -- plus the country's name,
     * which a stored value can carry where source code would not.
     *
     * **Each is matched the way the scanner documents it, and no laxer.** An earlier version of this method was laxer in two places and
     * both cried wolf at the platform's own generated data. The country code is matched as a WHOLE WORD, because `SA` inside `Salmiya` is a
     * street and not a market. The riyal is matched as a whole word and CASE-SENSITIVELY, which is what the scanner says of it -- `/SAR/i`
     * called a customer named `Sarah` a Saudi currency. The dialling code is {@see SaudiLiteralScanner::carriesTheDiallingCode}'s question,
     * because matched anywhere it called the `966` inside a random order group id a Saudi phone number, and failed CI on both engines.
     *
     * @return array<string, string> "table.column" => the value that carries a Saudi literal
     */
    private function theSaudiLiteralsStoredOnTheOrder(): array
    {
        $literals = [
            SaudiLiteralScanner::RIYAL,
            SaudiLiteralScanner::DIALLING_CODE,
            ...SaudiLiteralScanner::COUNTRY_CODES,
            'Saudi',
        ];
        $found = [];

        foreach (['orders', 'order_details'] as $table) {
            foreach (DB::table($table)->get() as $row) {
                foreach ((array) $row as $column => $value) {
                    if ($value === null || is_bool($value)) {
                        continue;
                    }

                    foreach ($literals as $literal) {
                        if ($this->carries(literal: $literal, value: (string) $value)) {
                            $found[$table . '.' . $column] = (string) $value;
                        }
                    }
                }
            }
        }

        return $found;
    }

    // ---- the scan reads a stored value the way the scanner documents it, and no laxer ---------------------------

    public function test_a_generated_order_group_id_that_happens_to_contain_966_is_not_read_as_a_dialling_code(): void
    {
        $this->aKuwaitiOrder();

        foreach (self::IDS_THAT_FAILED_CI as $generated) {
            $this->assertSame(
                [],
                $this->theVerdictOn($generated),
                'order_group_id is rand(1000, 9999) . "-" . Str::random(5) . "-" . time(), so about one checkout in nine hundred puts a '
                . "966 in the random prefix. THIS EXACT VALUE failed CI: {$generated}. A dialling code is where a phone NUMBER starts, "
                . 'and four digits are not one',
            );
        }
    }

    /** The bound is a length, so it is worth saying which lengths it draws the line between. */
    public function test_a_run_of_digits_carries_the_dialling_code_only_at_a_phone_number_s_length(): void
    {
        $scanner = new SaudiLiteralScanner();

        foreach (['966' => true, '96612345678' => true, '966501234567' => true, '00966501234567' => true] as $carries => $_) {
            $this->assertTrue($scanner->carriesTheDiallingCode((string) $carries), "{$carries} is the code, or the code and a number");
        }

        foreach (['9667', '96650', '9665012345', '9966', '1796389904'] as $doesNot) {
            $this->assertFalse($scanner->carriesTheDiallingCode($doesNot), "{$doesNot} is too short to be a number that starts with 966");
        }
    }

    public function test_a_saudi_dialling_code_stored_on_a_kuwaiti_order_is_still_caught(): void
    {
        $this->aKuwaitiOrder();

        foreach (['+966501234567', '00966501234567', '966501234567', '966'] as $saudi) {
            $this->assertSame(
                ['orders.order_group_id' => $saudi],
                $this->theVerdictOn($saudi),
                "the fix must not cost the scan its teeth: {$saudi} carries the dialling code where a dialling code goes",
            );
        }
    }

    public function test_a_value_that_merely_contains_sar_is_not_read_as_the_riyal(): void
    {
        $this->aKuwaitiOrder();

        foreach (['Sarah', 'Sargent', 'sari', 'SARAH', 'SAR1000'] as $notTheRiyal) {
            $this->assertSame(
                [],
                $this->theVerdictOn($notTheRiyal),
                "a case-insensitive substring called {$notTheRiyal} a Saudi currency. The scanner's own rule for the riyal is that it is "
                . 'matched exactly and case-sensitively -- a string that merely contains it is not it -- and this scan borrows the scanner\'s '
                . 'literals, so it must borrow its rules too',
            );
        }
    }

    public function test_the_riyal_itself_stored_on_a_kuwaiti_order_is_still_caught(): void
    {
        $this->aKuwaitiOrder();

        $this->assertSame(
            ['orders.order_group_id' => SaudiLiteralScanner::RIYAL],
            $this->theVerdictOn(SaudiLiteralScanner::RIYAL),
            'the riyal on a Kuwaiti order is the whole point of the scan and must still be found',
        );
    }

    /**
     * The scan's verdict on one planted value.
     *
     * It goes into `orders.order_group_id` because that is the column CI found a false hit in, and because the scan reads every column of
     * both tables -- so which column carries the value is immaterial to what these cases prove. One row is updated rather than all of them,
     * since the column is an identifier and a table-wide update could collide.
     *
     * @return array<string, string>
     */
    private function theVerdictOn(string $value): array
    {
        DB::table('orders')->where('id', DB::table('orders')->min('id'))->update(['order_group_id' => $value]);

        return $this->theSaudiLiteralsStoredOnTheOrder();
    }

    /**
     * One literal, matched as the scanner documents it and no laxer.
     *
     * The three shapes are deliberately different. The dialling code is a position in a number, so it is the scanner's own question. The
     * riyal and the country codes are CODES: whole words, case-sensitive, because `SAR` inside `Sarah` is a name and `SA` inside `Salmiya`
     * is a street. The country's NAME is ordinary text and stays a case-insensitive substring -- word-bounding it would miss a stored
     * `SaudiArabia`, and losing a real hit to tidy the rule up is the wrong trade.
     */
    private function carries(string $literal, string $value): bool
    {
        if ($literal === SaudiLiteralScanner::DIALLING_CODE) {
            return (new SaudiLiteralScanner())->carriesTheDiallingCode($value);
        }

        $isACode = $literal === SaudiLiteralScanner::RIYAL || in_array($literal, SaudiLiteralScanner::COUNTRY_CODES, true);
        $pattern = $isACode ? '/\b' . preg_quote($literal, '/') . '\b/' : '/' . preg_quote($literal, '/') . '/i';

        return preg_match($pattern, $value) === 1;
    }

    // ---- the market's own order carries none of them -----------------------------------------------------------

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
