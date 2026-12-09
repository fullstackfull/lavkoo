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
 * They now delegate to `CartService::calculateCartItemsData()`, which takes the scope rule as the `productsOfTheseIds` callback -- the one
 * thing that genuinely differed -- and `getCustomerCartData()` to `CartService::customerOfTheCart()`. These statements are what stops the
 * seventh copy arriving: a till whose own method does the arithmetic again rather than asking for it.
 *
 * The sale itself was the other pair of copies -- the quote and the sale -- and it is now collapsed too: both `placeOrder()` bodies moved
 * into `App\Services\Pos\TillSaleWriter`, which takes the panel as a `LedgerActor` and is the only thing besides the service that may
 * touch the arithmetic. The tokens are still looked for inside the six methods' own bodies, because that is where a seventh copy would be
 * pasted; `test_no_till_file_holds_the_arithmetic_at_all()` is the wider statement that the collapse made possible, and the two together
 * say a till may neither calculate inside a delegation nor keep a calculation anywhere else in its file.
 */
final class TheTillCalculatorHasOneOwnerTest extends TestCase
{
    /** The one owner of both calculations. */
    private const OWNER = 'app/Services/CartService.php';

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
     * The method each till declares, and the call its body has to be.
     *
     * @var array<string, string>
     */
    private const DELEGATES = [
        'calculateCartItemsData' => '$this->cartService->calculateCartItemsData(',
        'getCustomerCartData' => '$this->cartService->customerOfTheCart(',
    ];

    /**
     * The counter's customer read, which only the four screens that print a header declare.
     *
     * Kept apart from DELEGATES because `POSOrderController` does not declare it at all -- the admin one held a copy no screen called,
     * and that copy is deleted. Its two crashes are measured by `AFreshTillSessionShowsAWalkInCustomerTest`.
     */
    private const HEADER_READERS = [
        'app/Http/Controllers/Admin/POS/CartController.php',
        'app/Http/Controllers/Admin/POS/POSController.php',
        'app/Http/Controllers/Vendor/POS/CartController.php',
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

    public function test_the_six_tills_are_all_present_and_all_declare_both_methods(): void
    {
        $missing = [];

        foreach (self::TILLS as $till) {
            if (!is_file(base_path($till))) {
                $missing[] = $till . ' (file)';
                continue;
            }

            foreach (array_keys(self::DELEGATES) as $method) {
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

        foreach (self::TILLS as $till) {
            foreach (self::DELEGATES as $method => $call) {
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
     * A delegation is short.
     *
     * The longest of the six is the vendor fetch, which hands over four named arguments and a filter; 30 lines leaves room for that and
     * none for a calculation. This is the statement that catches a copy pasted back in BELOW a delegation that is left in place.
     */
    public function test_no_till_method_is_long_enough_to_hold_a_calculation(): void
    {
        $long = [];

        foreach (self::TILLS as $till) {
            foreach (array_keys(self::DELEGATES) as $method) {
                $lines = count(explode("\n", (string) $this->bodyOf($till, $method)));

                if ($lines > 30) {
                    $long[] = sprintf('%s::%s is %d lines', $till, $method, $lines);
                }
            }
        }

        $this->assertSame([], $long, "a delegation this long is holding something more than a delegation:\n" . implode("\n", $long));
    }

    /**
     * Nothing outside the service declares the calculation itself.
     *
     * `customerOfTheCart` is the service's own name for the customer read, so a second declaration of it anywhere is a second copy. The
     * calculator keeps the name the six tills call it by, so its own declaration is counted and required to be the service's.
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

        sort($declaredBy['customerOfTheCart']);
        $calculators = array_values(array_diff($declaredBy['calculateCartItemsData'], self::TILLS));
        sort($calculators);

        $this->assertSame([self::OWNER], $calculators, 'the till calculation is declared outside the service and outside the six tills that delegate to it');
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
    public function test_the_counters_customer_is_read_once_and_asked_for_by_the_four_screens_that_show_it(): void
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
