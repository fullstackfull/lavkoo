<?php

namespace Tests\Feature\Checkout;

use App\Services\Checkout\OrderCreatorRegister;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Tests\Support\OrderWriterScanner;
use Tests\TestCase;

/**
 * D1-01, last criterion: every path that writes an order either records the market it sold in, or is exempt on the record.
 *
 * The criterion names five creators outside the customer checkout. None of them is exempt: the tills record the market of the goods they
 * sell, and the marketplace dispatcher the market of the channel account the order was sold through, behind a switch of its own. What this
 * guards is that the register goes on saying which is which, and that a sixth creator is noticed.
 *
 * So this reads `OrderCreatorRegister` against the repository, in both directions:
 *
 *   - every file in the tree that places an order is in the register, so a new order creator fails here rather than being
 *     discovered later by a market whose orders came out blank. WHAT COUNTS AS PLACING ONE is asked of {@see OrderWriterScanner}, the
 *     token scanner `StorefrontOrderWritersTest` reads the tree with, and not of patterns of this test's own: see
 *     {@see filesThatWriteAnOrder} for the construct that used to walk past these nine tests untouched;
 *   - every file the register says records its market actually calls the recorder, so a stamp taken out of a till during a tidy-up
 *     fails here too;
 *   - the file it says records the market of its account asks the class that reads one, and the entry names the switch that is behind and
 *     why the account is asked and not the goods. What is written then is `ChannelOrderLandsInItsMarketTest`'s business.
 *
 * It also reads the SALE RULE half of the register (D1-16): a till says it asks `PointOfSaleSaleRule` and must call it, a creator behind
 * the route gate must be one whose routes carry `storefront.sellable`, and a creator that takes in an order somebody else has already sold
 * must say why it is not asked (M2-06), and with it what a stop of its market does: one placed before the stop is processed to the end, and
 * one placed after it is held for a person behind a setting of its own.
 *
 * The till half asserts that the CALL is there, not that it refuses anything. What the rule does, with
 * `gcc.storefronts.sale_gate.at_the_till` on as it ships, is `TheTillOfAStoppedMarketSellsNothingTest`'s business.
 *
 * It is a STRUCTURAL test and says so. That the checkout's stamp reaches every sub-order is proved behaviourally next door, by
 * `EachSubOrderCarriesItsOwnMarketTest`; the tills have their own tests. What cannot be proved behaviourally is the negative -- that
 * nothing ELSE writes an order -- and that is what reading the tree is for.
 *
 * TEETH, eight mutations, each applied and restored with `git status` clean afterwards. The first is the one that matters, because it was
 * GREEN before this class asked {@see OrderWriterScanner} instead of three regular expressions: a class in `app/Services/Checkout` writing
 * `$customer->orders()->create([...])` -> 1 red (it used to be 0, while `StorefrontOrderWritersTest` named it). The same class asking the
 * shared creator through a property called something other than `$orderRepo` -> 2 red, the census and the shared-creator test together.
 * `Order::create(` -> 1 red, which is the check that the constructs the patterns DID catch are still caught. Then the four this class
 * already had: the stamp taken out of the administrator's till -> 1 red; the marketplace dispatcher writing no column of its account's
 * market -> 1 red; the rule's call taken out of the seller app's till -> 1 red here (and 2 more in the till's own test); and two on the
 * new test: the shared creator added as a register ENTRY as well as an exclusion -> 1 red, and the shared creator no longer making a row
 * at all -> 1 red.
 *
 * One attempt came back INERT and the mutation was at fault rather than the test, which is worth writing down because the next person will
 * try the same one: `$this->order->create($data)` changed to `->newInstance($data)` left all ten green, because `newInstance` is ON the
 * scanner's `CREATING` list. That is deliberate conservatism in the scanner and not a false positive to fix -- an unsaved model is one
 * `->save()` away from a row, so it is flagged. A mutation of that line has to use a method on none of the scanner's lists
 * (`->getFirstWhere($data)` does, and reddens).
 *
 * 10 tests / 29 assertions, and it needs no database, so it is the same answer on every engine.
 */
class OrderCreatorsAreAccountedForTest extends TestCase
{
    /**
     * The one shared creator whose own file is NOT in the register, and the reason it is not.
     *
     * `OrderRepository::add()` is the function that makes the row for both panel tills, so a census of the code that MAKES rows names this
     * file and not theirs. This register answers a different question -- which SALE recorded its market -- and the answer belongs to the
     * call site that knows what sale it is, not to a repository method shared between two of them. So the two tills are the entries and
     * this file is left out, which is asserted by a test of its own rather than left to be inferred from a pattern list.
     */
    private const THE_SHARED_CREATOR = 'app/Repositories/OrderRepository.php';

    /** The types and method of that shared creator, in the spelling {@see OrderWriterScanner} takes. */
    private const SHARED_CREATOR_TYPES = ['OrderRepositoryInterface', 'OrderRepository'];

    private const SHARED_CREATOR_METHOD = 'add';

    /** @return list<string> every PHP file of app/ and Modules/, relative to the project root. */
    private function sourceFiles(): array
    {
        $files = [];

        foreach (['app', 'Modules'] as $tree) {
            $directory = base_path($tree);

            if (!is_dir($directory)) {
                continue;
            }

            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $path = ltrim(str_replace(base_path(), '', $file->getPathname()), DIRECTORY_SEPARATOR);

                // A module's own test directory is not an application order creator, and `Modules/TaxModule/tests` exists. It holds no PHP
                // file today, so this changes nothing now and stops a fixture that places an order from being demanded in this register.
                if (preg_match('#^Modules/[^/]+/tests/#', $path) === 1) {
                    continue;
                }

                $files[] = $path;
            }
        }

        sort($files);

        return $files;
    }

    /**
     * The files that place an order: one that makes the row itself, or one that asks the shared creator to make it.
     *
     * Both halves are asked of {@see OrderWriterScanner}, the token scanner `StorefrontOrderWritersTest` already reads the tree with,
     * rather than of a regular expression of this test's own. THE REASON IS MEASURED AND NOT STYLISTIC. This census used to be three
     * patterns -- `DB::table('orders')->insert`, `Order::create(` and `orderRepo->add(` -- and a class put in `app/Services/Checkout`
     * that writes `$customer->orders()->create([...])` left all nine of these tests GREEN while turning
     * `StorefrontOrderWritersTest::test_every_place_that_makes_a_row_of_orders_is_on_the_list_and_every_listed_one_is_still_there` red,
     * naming the class and the spelling. A register whose guard cannot see a new creator is the one failure mode this register exists to
     * prevent, and the repository already held the scanner that sees it. Asking the scanner for the caller half too is the same gain in the
     * other direction: `orderRepo->add(` matched one property name, where `callersIn()` follows the declared type, so the same call through
     * a differently named property, a static call or an instance the container hands over is no longer invisible.
     *
     * The two censuses stay DIFFERENT where they are meant to: see {@see THE_SHARED_CREATOR} for why the file that makes the row for both
     * panel tills is not an entry and the writer that asks it for one is. On the tree as it stands the two agree exactly -- this method
     * answered the same five files the patterns did when it replaced them, and answers four now that one writer serves both panel tills,
     * which is what makes the change safe to make as well as worth making.
     *
     * @return list<string>
     */
    private function filesThatWriteAnOrder(): array
    {
        $scanner = new OrderWriterScanner();
        $found = [];

        foreach ($this->sourceFiles() as $file) {
            if ($file === self::THE_SHARED_CREATOR) {
                continue;
            }

            $code = (string) file_get_contents(base_path($file));

            $makesTheRowItself = $scanner->writersIn(code: $code, file: $file) !== [];
            $asksTheSharedCreator = $scanner->callersIn(
                code: $code,
                types: self::SHARED_CREATOR_TYPES,
                method: self::SHARED_CREATOR_METHOD,
                file: $file,
            ) !== [];

            if ($makesTheRowItself || $asksTheSharedCreator) {
                $found[] = $file;
            }
        }

        return $found;
    }

    private function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }

    public function test_every_file_that_writes_an_order_is_in_the_register(): void
    {
        $unaccounted = array_values(array_diff($this->filesThatWriteAnOrder(), array_keys(OrderCreatorRegister::CREATORS)));

        $this->assertSame([], $unaccounted, implode("\n", [
            'A path writes an order row and is in no register entry, so nothing says whether it records the market it sold in:',
            ...$unaccounted,
            'Have it record the market it sells in, and add it to App\Services\Checkout\OrderCreatorRegister (D1-01).',
        ]));
    }

    public function test_the_register_names_no_path_that_does_not_write_an_order(): void
    {
        $gone = array_values(array_diff(array_keys(OrderCreatorRegister::CREATORS), $this->filesThatWriteAnOrder()));

        $this->assertSame([], $gone, implode("\n", [
            'The register names a path that no longer writes an order row:',
            ...$gone,
            'Take the entry out, or correct it: a register that lists paths which are gone stops being read.',
        ]));
    }

    /**
     * The one creator this register leaves out is left out on purpose, and the code that asks it is in instead.
     *
     * Without this, the exclusion in {@see filesThatWriteAnOrder} is a line of code that quietly shrinks what the register is checked
     * against -- and a shared creator that stopped being shared, or stopped making a row at all, would shrink it further with nothing
     * said. So all three facts are asserted: the file does make an order row, it is deliberately not an entry, and every file that asks
     * it for one is.
     */
    public function test_the_one_shared_creator_is_left_out_on_purpose_and_the_tills_that_ask_it_are_in(): void
    {
        $scanner = new OrderWriterScanner();
        $shared = (string) file_get_contents(base_path(self::THE_SHARED_CREATOR));

        $this->assertNotSame(
            [],
            $scanner->writersIn(code: $shared, file: self::THE_SHARED_CREATOR),
            self::THE_SHARED_CREATOR . ' is skipped by this register\'s census as the shared creator and no longer makes an order row. '
                . 'Take the exclusion out, because it is now hiding nothing and would hide the next creator written there.',
        );

        $this->assertArrayNotHasKey(
            self::THE_SHARED_CREATOR,
            OrderCreatorRegister::CREATORS,
            'The shared creator is an entry as well as an exclusion, so one order would be accounted for twice: once by the till that '
                . 'made the sale and once by the method it borrowed.',
        );

        $askers = [];

        foreach ($this->sourceFiles() as $file) {
            if ($file === self::THE_SHARED_CREATOR) {
                continue;
            }

            $asks = $scanner->callersIn(
                code: (string) file_get_contents(base_path($file)),
                types: self::SHARED_CREATOR_TYPES,
                method: self::SHARED_CREATOR_METHOD,
                file: $file,
            );

            if ($asks !== []) {
                $askers[] = $file;
            }
        }

        $this->assertSame([
            'app/Services/Pos/TillSaleWriter.php',
        ], $askers, 'The code that asks the shared creator for an order row is not the one writer of both panel tills any more. Whatever '
            . 'asks it now has to say what it does about the market it sold in, like every other creator in this register.');

        foreach ($askers as $asker) {
            $this->assertArrayHasKey($asker, OrderCreatorRegister::CREATORS, $asker . ' asks ' . self::THE_SHARED_CREATOR
                . ' for an order row and is in no register entry.');
        }
    }

    public function test_every_creator_that_claims_to_record_its_market_calls_the_recorder(): void
    {
        foreach (array_keys(OrderCreatorRegister::thatRecordTheirMarket()) as $file) {
            $code = $this->withoutComments((string) file_get_contents(base_path($file)));

            $this->assertMatchesRegularExpression(
                '#(OrderStorefrontSnapshot::class\)|\$(?:this->)?storefrontSnapshot)\s*(\)?)\s*(->|\n\s*->)?\s*record\(#',
                $code,
                $file . ' says it records the market of the orders it writes, and does not call ' . OrderCreatorRegister::RECORDER . '.',
            );
        }
    }

    public function test_a_creator_that_records_the_market_of_its_account_asks_the_reader_of_it_and_says_which_switch_that_is_behind(): void
    {
        [$reader, $method] = explode('::', OrderCreatorRegister::ACCOUNT_RECORDER);
        $this->assertTrue(method_exists($reader, $method), OrderCreatorRegister::ACCOUNT_RECORDER . ' is what such a creator is checked against and it does not exist.');
        $this->assertFalse(config(OrderCreatorRegister::ACCOUNT_RECORDER_SWITCH), OrderCreatorRegister::ACCOUNT_RECORDER_SWITCH . ' is a setting, and it ships off.');

        $creators = OrderCreatorRegister::thatRecordTheMarketOfTheirAccount();
        $this->assertNotSame([], $creators, 'the marketplace dispatcher is expected to be the creator whose market is its channel account\'s');

        foreach ($creators as $file => $creator) {
            $code = $this->withoutComments((string) file_get_contents(base_path($file)));

            $this->assertMatchesRegularExpression('#\bChannelOrderMarket \$market\b#', $code, $file . ' does not hold ' . $reader . '.');
            $this->assertStringContainsString(
                '$this->market->' . $method . '(',
                $code,
                $file . ' says it records the market of its channel account, and does not ask ' . OrderCreatorRegister::ACCOUNT_RECORDER . ' for it.',
            );
            $this->assertStringContainsString(
                OrderCreatorRegister::ACCOUNT_RECORDER_SWITCH,
                $creator['reason'] ?? '',
                $file . ' does not say which switch its record waits for, which cannot be told from an oversight while the switch is off.',
            );
            $this->assertNotEmpty($creator['decision'] ?? '', $file . ' does not say whose decision it records.');
        }
    }

    /**
     * The five creators the criterion names, each accounted for -- which is the criterion read back as an assertion. They are four
     * FILES, because the two panel tills are written by one.
     */
    public function test_the_creators_the_criterion_names_are_each_accounted_for(): void
    {
        $this->assertSame([
            'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => OrderCreatorRegister::RECORDS_ITS_MARKET,
            'app/Services/Odoo/StockAndOrders/Orders/MakesOrdersOfOdoo.php' => OrderCreatorRegister::RECORDS_ITS_MARKET,
            'app/Services/Pos/TillSaleWriter.php' => OrderCreatorRegister::RECORDS_ITS_MARKET,
            'app/Services/Refund/ExchangeOfAReturn.php' => OrderCreatorRegister::RECORDS_ITS_MARKET,
            'app/Services/SalesChannels/Dispatch/ChannelOrderMaterializer.php' => OrderCreatorRegister::RECORDS_THE_MARKET_OF_ITS_ACCOUNT,
            'app/Utils/OrderManager.php' => OrderCreatorRegister::RECORDS_ITS_MARKET,
        ], collect(OrderCreatorRegister::CREATORS)->map(fn (array $creator): string => $creator['state'])->sortKeys()->all());

        // The auction claim the criterion also names: there is no Auction module in this repository, so there is nothing to account for.
        // Asserted rather than assumed, because a module appearing later must bring its own entry with it.
        $this->assertDirectoryDoesNotExist(base_path('Modules/Auction'));
    }

    /** The recorder the register names is the real method, so renaming it cannot leave the register pointing at nothing. */
    public function test_the_recorder_the_register_names_exists(): void
    {
        $this->assertTrue(
            method_exists(OrderStorefrontSnapshot::class, 'record'),
            OrderCreatorRegister::RECORDER . ' is what every registered creator is checked against and it does not exist.',
        );
    }

    public function test_every_till_that_says_it_asks_the_sale_rule_calls_it(): void
    {
        $tills = OrderCreatorRegister::thatAskTheSaleRule();

        $this->assertCount(2, $tills, 'the three tills are the creators no storefront serves, so they are the ones that ask the rule, '
            . 'and two files write their sales: one for both panels, one for the seller app');

        foreach (array_keys($tills) as $file) {
            $code = $this->withoutComments((string) file_get_contents(base_path($file)));

            $this->assertMatchesRegularExpression(
                '#PointOfSaleSaleRule::class\)\s*->\s*marketThatMayNotSell\(#',
                $code,
                $file . ' says it asks the point-of-sale sale rule before a new sale and does not call ' . OrderCreatorRegister::SALE_RULE . '.',
            );

            // THAT the rule is asked before anything is written is NOT asserted here, and the first version of this test tried to:
            // it compared the POSITION of the two calls in the source, which passed for the two panels and failed for the seller app
            // because that controller asks the rule from a private helper DEFINED BELOW the method that writes the order. Source order
            // is not call order, so the measurement was wrong rather than the code. It is proved where it can be -- behaviourally, by
            // `TheTillOfAStoppedMarketSellsNothingTest` (the seller app's till, through its real route) and
            // `ThePanelTillsOfAStoppedMarketSellNothingTest` (the two panels, through the routes their own JavaScript posts to), each of
            // which refuses a sale and then asserts no order, no order line, no stock movement and no wallet debit.
        }
    }

    /** A creator the register puts behind the route gate must have routes that carry it, or the register is describing a gate nobody applies. */
    public function test_a_creator_behind_the_route_gate_is_reachable_only_through_routes_that_carry_it(): void
    {
        $behindTheGate = array_filter(
            OrderCreatorRegister::CREATORS,
            static fn (array $creator): bool => $creator['sale_rule'] === OrderCreatorRegister::BEHIND_THE_ROUTE_GATE,
        );

        $this->assertNotSame([], $behindTheGate, 'the customer checkout is expected to be the creator behind the route gate');

        $routeFiles = implode("\n", array_map(
            static fn (string $file): string => (string) file_get_contents(base_path($file)),
            ['routes/web/routes.php', 'routes/rest_api/v1/api.php'],
        ));

        $this->assertStringContainsString(
            OrderCreatorRegister::ROUTE_GATE,
            $routeFiles,
            'the register says the checkout is behind ' . OrderCreatorRegister::ROUTE_GATE . ' and no route file applies it.',
        );
    }

    /** Every entry says something about the sale rule, and a creator that is not gated says why -- the D1-16 half of this register. */
    public function test_every_creator_states_its_sale_rule_and_an_ungated_one_says_why(): void
    {
        foreach (OrderCreatorRegister::CREATORS as $file => $creator) {
            $this->assertContains($creator['sale_rule'] ?? '', [
                OrderCreatorRegister::ASKS_THE_SALE_RULE,
                OrderCreatorRegister::BEHIND_THE_ROUTE_GATE,
                OrderCreatorRegister::NOT_A_NEW_SALE,
            ], $file . ' says nothing about the sale rule it applies (D1-16).');

            if (($creator['sale_rule'] ?? '') === OrderCreatorRegister::NOT_A_NEW_SALE) {
                $this->assertNotEmpty(
                    $creator['sale_rule_reason'] ?? '',
                    $file . ' is not gated and does not say why, which cannot be told from a creator nobody gated.',
                );
            }
        }
    }
}
