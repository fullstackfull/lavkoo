<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * The money a till quotes is worked out in one place, and the six till screens only ask it.
 *
 * `calculateCartItemsData()` is what every POS screen prints its figures from: the item count, the quantity, the subtotal, the tax, the
 * discount on the goods and the total a cashier reads out. The repository held six copies of it -- `Admin\POS\CartController`,
 * `Admin\POS\POSController`, `Admin\POS\POSOrderController` and the three vendor twins -- differing only in the product fetch, which the
 * vendor copies scope to the signed-in seller and the admin copies do not. Six copies of one calculation is six places a rounding rule or a
 * discount order can be corrected in five, and `TheSixTillsPriceOneCartAlikeTest` is what measured them equal before they were collapsed:
 * admin 320.00 over 2 lines and 5 units, vendor 120.00 over 1 line and 3 units.
 *
 * The calculation moved to `CartService::calculateCartItemsData()`, which takes the scope rule as the `productsOfTheseIds` callback -- the
 * one thing that genuinely differed -- and the customer read to `CartService::customerOfTheCart()`. What stayed behind was the GLUE: each
 * till kept its own `getCustomerCartData()`, its own `calculateCartItemsData()` delegation and its own composition of the two, nineteen
 * declarations in all. That glue is `App\Services\Pos\TillCounter` now, which takes the panel as a `LedgerActor`, so each till declares
 * ONE method and its body is one line. These statements are what stops the seventh copy arriving: a till whose own method does the
 * arithmetic again, or builds the composition again, rather than asking for it.
 *
 * The sale itself was the other pair of copies -- the quote and the sale -- and it is now collapsed too: both `placeOrder()` bodies moved
 * into `App\Services\Pos\TillSaleWriter`, which takes the same `LedgerActor` and is the only thing besides the service that may touch
 * the arithmetic. The two sale controllers' last pair of twins went the same way: `getAllHoldOrdersView()` and `cancelOrder()` are
 * `Services\Pos\TillCart`'s now, so those controllers declare no counter read of their own at all -- `getHoldOrderCalculationData()`
 * is in {@see TAKEN_OVER} with the other glue, and what is checked of them here is that their two actions are the delegations. The tokens are still looked for inside each till's own method body, because that is where a seventh copy would be
 * pasted; `test_no_till_file_holds_the_arithmetic_at_all()` is the wider statement that the collapse made possible, and the two together
 * say a till may neither calculate inside a delegation nor keep a calculation anywhere else in its file.
 */
final class TheTillCalculatorHasOneOwnerTest extends TestCase
{
    /** The one owner of both calculations. */
    private const OWNER = 'app/Services/CartService.php';

    /** The one reader of a till counter: the composition the six tills each used to declare for themselves. */
    private const COUNTER = 'app/Services/Pos/TillCounter.php';

    /** The one place that says whose products a till may sell. */
    private const SCOPE = 'app/Services/Pos/TillProductScope.php';

    /** The one writer of a counter sale, which asks the same scope rule the counter reader asks. */
    private const SALE_WRITER = 'app/Services/Pos/TillSaleWriter.php';

    /** The six till screens, as the files that hold them. */
    private const TILLS = [
        'app/Http/Controllers/Admin/POS/CartController.php',
        'app/Http/Controllers/Admin/POS/POSController.php',
        'app/Http/Controllers/Admin/POS/POSOrderController.php',
        'app/Http/Controllers/Vendor/POS/CartController.php',
        'app/Http/Controllers/Vendor/POS/POSController.php',
        'app/Http/Controllers/Vendor/POS/POSOrderController.php',
    ];

    /**
     * What each till declares now, and the call each of those bodies has to be.
     *
     * The four screen controllers answer a single cart, so each declares `getCartData()` over the counter reader. The two sale
     * controllers used to declare `getHoldOrderCalculationData()` for the same purpose -- they price a cart only as one of the
     * carts a cashier has put aside -- and they declare NO counter read at all now: their two hold-carts actions were the last
     * pure twins of the pair, and both moved into `Services\Pos\TillCart`, so what is left to check of them is that those
     * actions are the delegations. Nothing else of the nineteen is left: a till that declares `getCustomerCartData()`, its own
     * `calculateCartItemsData()` or `getHoldOrderCalculationData()` again is refused by
     * {@see test_a_till_declares_nothing_of_the_glue_the_counter_reader_took_over()}.
     *
     * The two `CartController`s carry four delegations beside that one: the cart tabs a cashier works -- take a line off, clear the
     * counter, resume a held tab, open a new one -- were the same method twice, and `TheTwoTillsKeepTheirCartTabsAlikeTest` measured
     * them before the collapse. The vendor's clear said nothing in either case and the admin's said "cleared" with no counter open at
     * all, so the pair was not equal to begin with; one copy in `Services\Pos\TillCart` is what settled it.
     *
     * @var array<string, array<int, array{0: string, 1: string}>>
     */
    private const DELEGATES = [
        'app/Http/Controllers/Admin/POS/CartController.php' => [
            ['getCartData', '$this->tillCounter->cart('],
            ['removeCart', '$this->tillCart->removeLine('],
            ['clearSessionCartIds', '$this->tillCart->clearTheCounter('],
            ['changeCart', '$this->tillCart->resumeTab('],
            ['addNewCartId', '$this->tillCart->openANewTab('],
        ],
        'app/Http/Controllers/Admin/POS/POSController.php' => [
            ['getCartData', '$this->tillCounter->cart('],
            ['getSearchedProductsView', '$this->tillCart->searchTheShelf('],
            ['changeCustomer', '$this->tillCart->changeTheCounterCustomer('],
        ],
        'app/Http/Controllers/Admin/POS/POSOrderController.php' => [
            ['getAllHoldOrdersView', '$this->tillCart->heldCartsPanel('],
            ['cancelOrder', '$this->tillCart->cancelHeldCart('],
        ],
        'app/Http/Controllers/Vendor/POS/CartController.php' => [
            ['getCartData', '$this->tillCounter->cart('],
            ['removeCart', '$this->tillCart->removeLine('],
            ['clearSessionCartIds', '$this->tillCart->clearTheCounter('],
            ['changeCart', '$this->tillCart->resumeTab('],
            ['addNewCartId', '$this->tillCart->openANewTab('],
        ],
        'app/Http/Controllers/Vendor/POS/POSController.php' => [
            ['getCartData', '$this->tillCounter->cart('],
            ['getSearchedProductsView', '$this->tillCart->searchTheShelf('],
            ['changeCustomer', '$this->tillCart->changeTheCounterCustomer('],
        ],
        'app/Http/Controllers/Vendor/POS/POSOrderController.php' => [
            ['getAllHoldOrdersView', '$this->tillCart->heldCartsPanel('],
            ['cancelOrder', '$this->tillCart->cancelHeldCart('],
        ],
    ];

    /** The glue the counter reader took over, which no till may declare again. */
    private const TAKEN_OVER = ['getCustomerCartData', 'calculateCartItemsData', 'getHoldOrderCalculationData'];

    /**
     * The counter's customer read, which only the screens that print a header declare.
     *
     * Kept apart from DELEGATES because `POSOrderController` does not declare it at all -- the admin one held a copy no screen called,
     * and that copy is deleted. Its two crashes are measured by `AFreshTillSessionShowsAWalkInCustomerTest`.
     *
     * The two `CartController`s left the list when their four cart-tab actions moved into `Services\Pos\TillCart`: nothing in either
     * file called their copy of the read any more -- the header is printed by the two `POSController::index` screens and by the cart
     * partial those actions re-render, which asks `TillCart` for it -- so both copies are deleted, and a till that declares the read
     * again without calling it is refused by the statement below.
     */
    private const HEADER_READERS = [
        'app/Http/Controllers/Admin/POS/POSController.php',
        'app/Http/Controllers/Vendor/POS/POSController.php',
    ];

    /**
     * The calculation's own instruments. A till method that names one of these is working the figures out itself, whatever it then returns.
     *
     * `getTotalCalculation` is left out on purpose: `Services\Pos\PosSaleTotal` names it legitimately, and this list is read against method
     * bodies in the six tills alone, where none of the four belongs.
     */
    private const ARITHMETIC = [
        'filterSessionCartList',
        'getCartTotalDiscountPrice',
        'getCartSubtotalCalculation',
        'getTotalCalculation',
        'getCartItemTax',
        'convertPrice',
    ];

    public function test_the_six_tills_are_all_present_and_each_declares_the_one_method_it_is_read_for(): void
    {
        $missing = [];

        foreach (self::TILLS as $till) {
            if (!is_file(base_path($till))) {
                $missing[] = $till . ' (file)';
                continue;
            }

            foreach (self::DELEGATES[$till] as [$method]) {
                if ($this->bodyOf($till, $method) === null) {
                    $missing[] = $till . '::' . $method;
                }
            }
        }

        $this->assertSame([], $missing, "the scan is reading less than it was written against:\n" . implode("\n", $missing));
    }

    public function test_each_till_asks_for_its_figures_instead_of_working_them_out(): void
    {
        $calculating = [];

        foreach (self::DELEGATES as $till => $delegations) {
            foreach ($delegations as [$method, $call]) {
                $body = (string) $this->bodyOf($till, $method);

                if (!str_contains($body, $call)) {
                    $calculating[] = $till . '::' . $method . ' does not call ' . $call . ')';
                }

                foreach (self::ARITHMETIC as $instrument) {
                    if (str_contains($body, $instrument)) {
                        $calculating[] = $till . '::' . $method . ' works the figures out itself (' . $instrument . ')';
                    }
                }
            }
        }

        $this->assertSame([], $calculating, "these till methods are a second copy of the calculation, not a request for it:\n" . implode("\n", $calculating));
    }

    /**
     * And a till declares none of the glue the counter reader took over.
     *
     * The nineteen declarations were the glue, not the arithmetic: six `getCustomerCartData()`, six `calculateCartItemsData()`
     * delegations and seven compositions of the two, one of which no screen even called. A till that declares either name again is
     * building the composition for itself a second time, which is how nineteen came about.
     */
    public function test_a_till_declares_nothing_of_the_glue_the_counter_reader_took_over(): void
    {
        $declared = [];

        foreach (self::TILLS as $till) {
            foreach (self::TAKEN_OVER as $method) {
                if ($this->bodyOf($till, $method) !== null) {
                    $declared[] = $till . '::' . $method;
                }
            }
        }

        $this->assertSame([], $declared, "a till is declaring the glue again:\n" . implode("\n", $declared));
    }

    /**
     * The counter reader is the only caller of either half, which is the statement that keeps the composition in one place.
     *
     * Stronger than counting declarations: a second composition would not have to declare anything the scan above looks for, it would
     * only have to CALL the service's two halves and merge them. There is one call of each in the whole of `app` and `Modules`, and it
     * is in the counter reader.
     */
    public function test_the_two_halves_are_asked_for_in_one_place_only(): void
    {
        $callers = ['calculateCartItemsData' => [], 'customerOfTheCart' => []];

        foreach ($this->phpFilesIn(['app', 'Modules']) as $file) {
            $relative = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file);
            $source = (string) file_get_contents($file);

            foreach (array_keys($callers) as $method) {
                if (str_contains($source, '->' . $method . '(')) {
                    $callers[$method][] = $relative;
                }
            }
        }

        sort($callers['calculateCartItemsData']);
        sort($callers['customerOfTheCart']);

        $this->assertSame([self::COUNTER], $callers['calculateCartItemsData'], 'the till calculation is asked for somewhere besides the one counter reader');
        $this->assertSame([self::COUNTER], $callers['customerOfTheCart'], "the service's customer read is asked for somewhere besides the one counter reader");
    }

    /**
     * Whose products a till may sell is said once, and both the reader and the writer ask it.
     *
     * The rule -- `added_by` and `seller_id` for the vendor panel, no filter at all for the admin panel -- was written out four times:
     * once in the sale writer and once in each vendor till's own product fetch. It is `TillProductScope` now, and the two files that
     * price and write a counter sale must ASK it rather than spell it out, or a vendor till prices another seller's goods again.
     */
    public function test_the_panels_product_scope_is_declared_once_and_asked_for_by_both(): void
    {
        $literal = "'added_by' => 'seller', 'seller_id'";

        $this->assertStringContainsString($literal, (string) file_get_contents(base_path(self::SCOPE)), 'the scope rule is no longer in the file that is supposed to hold it');

        foreach ([self::COUNTER, self::SALE_WRITER] as $asker) {
            $source = (string) file_get_contents(base_path($asker));

            $this->assertStringContainsString('TillProductScope::of(', $source, $asker . ' does not ask for the panel product scope');
            $this->assertStringNotContainsString($literal, $source, $asker . ' spells the scope rule out again instead of asking for it');
        }

        foreach (self::DELEGATES as $till => $delegations) {
            foreach ($delegations as [$method]) {
                $body = (string) $this->bodyOf($till, $method);

                $this->assertStringNotContainsString($literal, $body, $till . '::' . $method . ' scopes the cart fetch itself again');
            }
        }
    }

    /**
     * And no till file holds the arithmetic at all, which only became true when the sale moved.
     *
     * Until `placeOrder()` was collapsed into {@see \App\Services\Pos\TillSaleWriter}, both `POSOrderController`s called
     * `filterSessionCartList`, `getCartTotalDiscountPrice` and `getCartSubtotalCalculation` directly to write a sale, which is why the
     * statement above reads method bodies rather than whole files. Nothing in the six does now, so the stronger statement can be made:
     * an instrument named here may appear in the service, in the one sale writer, and in no till.
     */
    public function test_no_till_file_holds_the_arithmetic_at_all(): void
    {
        $calculating = [];

        foreach (self::TILLS as $till) {
            $source = (string) file_get_contents(base_path($till));

            foreach (self::ARITHMETIC as $instrument) {
                if (str_contains($source, $instrument)) {
                    $calculating[] = $till . ' mentions ' . $instrument;
                }
            }
        }

        $this->assertSame([], $calculating, "a till is working the figures out somewhere in its own file:\n" . implode("\n", $calculating));
    }

    /**
     * A delegation is one line.
     *
     * The bound was 30 while the longest of the six was the vendor product fetch, which handed over four named arguments and a filter.
     * Each till now passes a cart name and its own panel and nothing else, so the body is a brace, a `return` and a brace: 5 leaves room
     * for a line wrapped at the margin and none for anything else. This is the statement that catches a copy pasted back in BELOW a
     * delegation that is left in place.
     */
    public function test_no_till_method_is_long_enough_to_hold_a_calculation(): void
    {
        $long = [];

        foreach (self::DELEGATES as $till => $delegations) {
            foreach ($delegations as [$method]) {
                $lines = count(explode("\n", (string) $this->bodyOf($till, $method)));

                if ($lines > 5) {
                    $long[] = sprintf('%s::%s is %d lines', $till, $method, $lines);
                }
            }
        }

        $this->assertSame([], $long, "a delegation this long is holding something more than a delegation:\n" . implode("\n", $long));
    }

    /**
     * Nothing anywhere declares either half a second time.
     *
     * Both names are the service's own, so a second declaration of either, wherever it is, is a second copy. The six tills were allowed
     * their own `calculateCartItemsData()` while they each held a delegation of that name; they declare neither now, so the list is
     * required to be the service alone and no exception is carved out for them.
     */
    public function test_the_calculation_is_declared_once_and_in_the_service(): void
    {
        $declaredBy = ['calculateCartItemsData' => [], 'customerOfTheCart' => []];

        foreach ($this->phpFilesIn(['app', 'Modules']) as $file) {
            $source = (string) file_get_contents($file);
            $relative = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file);

            foreach (array_keys($declaredBy) as $method) {
                if (preg_match('/function\s+' . $method . '\s*\(/', $source) === 1) {
                    $declaredBy[$method][] = $relative;
                }
            }
        }

        sort($declaredBy['calculateCartItemsData']);
        sort($declaredBy['customerOfTheCart']);

        $this->assertSame([self::OWNER], $declaredBy['calculateCartItemsData'], 'the till calculation is declared outside the service');
        $this->assertSame([self::OWNER], $declaredBy['customerOfTheCart'], "the service's customer read has a second declaration");
    }

    /** The service's own calculator is the long one: the collapse moved the work, it did not delete it. */
    public function test_the_service_holds_the_calculation_the_tills_gave_up(): void
    {
        $body = (string) $this->bodyOf(self::OWNER, 'calculateCartItemsData');

        $this->assertGreaterThan(40, count(explode("\n", $body)), 'the calculator in the service is too short to be the calculation the six tills used to hold');

        foreach (['filterSessionCartList', 'getCartTotalDiscountPrice', 'getCartSubtotalCalculation', 'getTotalCalculation'] as $instrument) {
            $this->assertStringContainsString($instrument, $body, "the service's calculator no longer uses {$instrument}, so the figures it answers are not the ones measured");
        }
    }

    /**
     * The header read is declared only where a screen prints it, and only as a request to the service.
     *
     * Two variants of it crashed where the other was safe: the cart screens guarded the unset cart key and then read `f_name` off a null
     * row, the till screens did the reverse. A copy that reads the session key apart is how that came about, so a till method that names
     * `SessionKey::CURRENT_USER` or takes `explode(` to it is refused here whatever else it does.
     */
    public function test_the_counters_customer_is_read_once_and_asked_for_by_the_screens_that_show_it(): void
    {
        $wrong = [];

        foreach (self::TILLS as $till) {
            $body = $this->bodyOf($till, 'getCustomerDataFromSessionForPOS');

            if (!in_array($till, self::HEADER_READERS, true)) {
                if ($body !== null) {
                    $wrong[] = $till . ' declares the header read, which no screen of it calls';
                }

                continue;
            }

            if ($body === null) {
                $wrong[] = $till . ' no longer declares the header read its screens call';
                continue;
            }

            if (!str_contains($body, '$this->cartService->customerAtTheCounter(')) {
                $wrong[] = $till . ' does not ask the service for the counter customer';
            }

            foreach (['CURRENT_USER', 'explode(', 'Walk-In Customer'] as $ownReading) {
                if (str_contains($body, $ownReading)) {
                    $wrong[] = $till . ' reads the cart key itself (' . $ownReading . '), which is how the two variants drifted apart';
                }
            }
        }

        $this->assertSame([], $wrong, "the counter customer is read in more than one place again:\n" . implode("\n", $wrong));
    }

    /** And the service's own reader keeps both guards the two variants had one each of. */
    public function test_the_services_header_reader_guards_the_unset_key_and_the_missing_row(): void
    {
        $body = (string) $this->bodyOf(self::OWNER, 'customerAtTheCounter');

        $this->assertStringContainsString('$cartKey ?', $body, 'the unset cart key is what raised "Undefined array key 2" on a fresh session');
        $this->assertStringContainsString('?? null', $body, 'and a key with no id in it is a walk-in, not an explode past the end');
        $this->assertStringContainsString('$currentCustomerData', $body);
        $this->assertStringContainsString('getCustomerInfo', $body, 'the missing-row reading, which is also what asks for a new cart id');
    }

    /** The body of one method, brace-matched from its signature, or null when the file does not declare it. */
    private function bodyOf(string $relativePath, string $method): ?string
    {
        $source = (string) file_get_contents(base_path($relativePath));

        if (preg_match('/function\s+' . $method . '\s*\(/', $source, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $open = strpos($source, '{', (int) $match[0][1]);

        if ($open === false) {
            return null;
        }

        $depth = 0;

        for ($at = $open; $at < strlen($source); $at++) {
            $depth += match ($source[$at]) {
                '{' => 1,
                '}' => -1,
                default => 0,
            };

            if ($depth === 0) {
                return substr($source, $open, $at - $open + 1);
            }
        }

        return null;
    }

    /** @return list<string> */
    private function phpFilesIn(array $directories): array
    {
        $files = [];

        foreach ($directories as $directory) {
            $path = base_path($directory);

            if (!is_dir($path)) {
                continue;
            }

            /** @var iterable<\SplFileInfo> $found */
            $found = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

            foreach ($found as $file) {
                if ($file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }

        return $files;
    }
}
