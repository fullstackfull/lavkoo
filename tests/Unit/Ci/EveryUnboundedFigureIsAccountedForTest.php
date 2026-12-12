<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Every posted figure this application asks for without saying what it may hold is accounted for, with the reason.
 *
 * Five defects of round 19 were one sentence -- `'field' => 'required'`, which says the field must BE there and nothing about what it may be:
 *
 *  - `orders.deliveryman_charge` (ea202ece): a negative charge debited the rider's wallet with no ledger row behind it.
 *  - a coupon's four figures (0829e2ab): a word was a 500 on the panels, a coupon nobody could use on the seller app.
 *  - what a customer pays for delivery, at ten screens (0ca9d75c): a word was a TypeError, a negative figure `cost * quantity` off the bill.
 *  - a wallet bonus cap (ee9519a9): a negative cap took money off a top-up and the row recorded the bonus as a debit.
 *  - the paging of nine list routes: `limit=banana` and `offset=banana` were a TypeError, `limit=-5` a statement no engine parses.
 *
 * Every one was found by hand. `docs/gcc/tools/which_figures_are_asked_for_without_a_bound.php` is the mechanical answer, and this test is
 * what makes it a closed family rather than a sweep somebody ran once: the tool's answer over the real tree must be exactly the register
 * below, so a NEW unbounded figure fails this test, and a register entry that has been fixed (or renamed) fails it too.
 *
 * Each entry is a question answered by READING the code, not by the tool, which cannot see past the rule set. The three kinds:
 *
 *  - the name matched a money or count word but the field is not a figure at all -- a status, a type, an id, free text;
 *  - a real figure bounded somewhere the tool cannot look -- inside the service behind the controller, or by its own `withValidator`;
 *  - a figure asked for and then never read, where what is stored is worked out by the server.
 *
 * It lives in tests/Unit/Ci with the other guards of this programme's instruments, and like them it reads files and opens no connection.
 */
class EveryUnboundedFigureIsAccountedForTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/which_figures_are_asked_for_without_a_bound.php';

    /**
     * Every hit the tool reports over `app/` and `Modules/`, as `path` => `field` => the reason it is not a defect.
     *
     * @var array<string, array<string, string>>
     */
    private const ACCOUNTED_FOR = [
        // -- The name matched; the field is not a figure.
        'Modules/TaxModule/app/Http/Requests/SystemTaxSetupUpdateRequest.php' => [
            'tax_ids' => 'a list of tax row ids, not an amount of tax',
        ],
        // `refund_status` was here as a word the handler compared against its own list. It is gone because cfaef273 gave it
        // RefundRequest::STATUSES, so the net no longer reports it -- which is this register failing in the direction it was
        // built for, and the reason it is a test rather than a document.
        'app/Http/Controllers/RestAPI/v2/seller/RefundController.php' => [
            'refund_request_id' => 'an id, not a figure; the word `refund` in its name is what the net matched on',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/RefundController.php' => [
            'refund_request_id' => 'an id, not a figure; the word `refund` in its name is what the net matched on',
        ],
        'app/Http/Controllers/Web/UserProfileController.php' => [
            'refund_reason' => 'free text the customer types, matched only by the name ending in a word this net watches for',
            'amount' => 'asked for and never read: the figure stored is OrderManager::getRefundDetailsForSingleOrderDetails(...)[\'total_refundable_amount\']',
        ],
        'app/Http/Requests/API/v1/RefundStoreRequest.php' => [
            'refund_reason' => 'free text the customer types; the `amount` beside it in this same rule set does ask numeric|min:0',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/CouponController.php' => [
            'discount_type' => 'the words `amount` and `percentage`, not a figure; the coupon pass bounded the four figures around it',
        ],
        'app/Http/Requests/Admin/CouponAddRequest.php' => [
            'discount_type' => 'the words `amount` and `percentage`, not a figure',
        ],
        'app/Http/Requests/Admin/CouponUpdateRequest.php' => [
            'discount_type' => 'the words `amount` and `percentage`, not a figure',
        ],
        'app/Http/Requests/Vendor/CouponRequest.php' => [
            'discount_type' => 'the words `amount` and `percentage`, not a figure',
        ],
        'app/Http/Requests/Vendor/CouponUpdateRequest.php' => [
            'discount_type' => 'the words `amount` and `percentage`, not a figure',
        ],
        'app/Http/Requests/Vendor/ShopVacationRequest.php' => [
            'vacation_duration_type' => 'a radio word (`until_change`, `one_day`), checked by this request\'s own after() closure',
        ],
        'app/Http/Requests/API/v3/SellerRegistrationRequest.php' => [
            'tax_identification_number' => 'an identifier, asked as nullable|string; `tax` is the word that matched',
        ],
        'app/Http/Requests/Admin/VendorAddRequest.php' => [
            'tax_identification_number' => 'an identifier, asked as nullable|string',
        ],
        'app/Http/Requests/Vendor/VendorAddRequest.php' => [
            'tax_identification_number' => 'an identifier, asked as nullable|string',
        ],
        'app/Http/Requests/Vendor/VendorOtherSetupRequest.php' => [
            'tax_identification_number' => 'an identifier, asked as nullable|string',
        ],
        'app/Http/Controllers/RestAPI/v2/seller/ShippingMethodController.php' => [
            'duration' => 'free text ("3 days"): the form\'s input is type="text" and the value is shown back verbatim',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/ShippingMethodController.php' => [
            'duration' => 'free text ("3 days"), as the v2 route above: the form\'s input is type="text"',
        ],
        'app/Http/Requests/Admin/ShippingMethodRequest.php' => [
            'duration' => 'free text ("3 days"), as above; the `cost` beside it asks ShippingMethod::COST_RULES',
        ],
        'app/Http/Requests/Vendor/ShippingMethodRequest.php' => [
            'duration' => 'free text ("3 days"), as above; the `cost` beside it asks ShippingMethod::COST_RULES',
        ],

        // -- A real figure, bounded where the tool cannot look.
        'app/Http/Controllers/RestAPI/v1/CartController.php' => [
            'quantity' => 'bounded inside CartManager::update_cart_qty, whose own comment records the measurement that put it there',
        ],
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php' => [
            'quantity' => 'the barcode sheet: ProductBarcodeSheetService::isAllowedQuantity() is filter_var(FILTER_VALIDATE_INT, min_range 1, max_range MOST_LABELS), a harder bound than a rule',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => [
            'quantity' => 'the barcode sheet, as the v2 route above: isAllowedQuantity() is the harder bound',
        ],
        // `Customer/PaymentController => amount` was here, excused as "refused unless it is between the minimum_add_fund_amount and
        // maximum_add_fund_amount settings". The range half was true; the reading half was never checked. With no `numeric`, the figure
        // reached floatval() as text, so "1,000" became 1.0 -- inside any sane range, and therefore invisible to the very check the
        // reason cited. It asks `required|numeric|min:0.01` now, so the net no longer reports it.
        'app/Http/Requests/Admin/ClearanceSaleSetupRequest.php' => [
            'clearance_sale_duration' => 'not a figure but a date RANGE string, which this request\'s own withValidator closure explodes and checks',
            // `discount_type` was here, excused as "the words `amount` and `percentage`, not a figure". That reason was WRONG
            // as well as stale: this column holds `flat` and `product_wise`, and the coupon requests are where `amount` and
            // `percentage` live. It is bounded now, by StockClearanceSetup::DISCOUNT_TYPES, so the net no longer reports it.
        ],
        'Modules/TaxModule/app/Http/Controllers/Api/V1/TaxController.php' => [
            'quantity' => 'declared in getCalculateTax\'s rules and never read: the handler calls CalculateTaxService with storeData: false and passes neither',
            'addonQuantity' => 'declared in the same rule set and never read, as the `quantity` beside it',
        ],

        // -- Asked for, never stored.
        'app/Http/Controllers/Admin/Order/OrderController.php' => [
            'order_due_amount' => 'only ever compared with $order[\'edit_due_amount\'] and refused when unequal; nothing is written from it',
        ],
        'app/Http/Controllers/Vendor/Order/OrderController.php' => [
            'order_due_amount' => 'only ever compared with $order[\'edit_due_amount\'], as above',
        ],
    ];

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = sys_get_temp_dir() . '/gcc-figures-' . getmypid();
        $this->removeSandbox();
    }

    protected function tearDown(): void
    {
        $this->removeSandbox();

        parent::tearDown();
    }

    public function test_the_tool_answers_the_register_and_nothing_else(): void
    {
        $reported = $this->askTheNet();
        $registered = [];

        foreach (self::ACCOUNTED_FOR as $file => $fields) {
            foreach (array_keys($fields) as $field) {
                $registered[] = $file . "\t" . $field;
            }
        }

        sort($registered);

        $this->assertSame(
            $registered,
            $reported,
            "The census and this register disagree.\n\nReported and not accounted for (read the code, then add an entry with the reason -- "
            . "or fix the figure):\n  " . implode("\n  ", array_diff($reported, $registered))
            . "\n\nAccounted for and no longer reported (the figure was bounded, renamed or removed: take the entry out):\n  "
            . implode("\n  ", array_diff($registered, $reported)),
        );
    }

    public function test_every_file_in_the_register_is_still_in_the_tree(): void
    {
        $gone = [];

        foreach (array_keys(self::ACCOUNTED_FOR) as $file) {
            if (!is_file($this->repositoryRoot() . '/' . $file)) {
                $gone[] = $file;
            }
        }

        $this->assertSame([], $gone, "A register entry names a file that is not there:\n  " . implode("\n  ", $gone));
    }

    public function test_every_reason_says_something(): void
    {
        foreach (self::ACCOUNTED_FOR as $file => $fields) {
            foreach ($fields as $field => $reason) {
                $this->assertGreaterThan(
                    30,
                    strlen($reason),
                    $file . "'s " . $field . ' is accounted for by a reason too short to be one',
                );
            }
        }
    }

    public function test_the_net_still_finds_an_unbounded_figure(): void
    {
        $this->write('app/Http/Controllers/PlantedController.php', <<<'PHP'
        <?php

        class PlantedController
        {
            public function store(Request $request)
            {
                $request->validate([
                    'name' => 'required|max:20',
                    'commission_amount' => 'required',
                ]);
            }
        }
        PHP);

        $this->assertSame(
            ["app/Http/Controllers/PlantedController.php\tcommission_amount"],
            $this->askTheNet(tree: $this->sandbox),
            'the net did not report a money figure asked for with nothing but `required`, so its silence over the real tree proves nothing',
        );
    }

    public function test_the_net_does_not_report_a_figure_that_is_bounded(): void
    {
        $this->write('app/Http/Controllers/BoundedController.php', <<<'PHP'
        <?php

        class BoundedController
        {
            public function store(Request $request)
            {
                $request->validate([
                    'commission_amount' => ['required', 'numeric', 'min:0'],
                    'cost' => ['required', 'array'],
                    'cost.*' => CategoryShippingCost::COST_RULES,
                    'limit' => PagedList::SIZE_RULES,
                ]);
            }
        }
        PHP);

        $this->assertSame(
            [],
            $this->askTheNet(tree: $this->sandbox),
            'the net reported a figure that IS bounded -- by its own rules, by its element rule, or by a named rule set -- which would make '
            . 'its answer over the real tree a list of fixes',
        );
    }

    /** @return list<string> the `path<TAB>field` lines the tool reports, sorted */
    private function askTheNet(?string $tree = null): array
    {
        $command = sprintf(
            'cd %s && TREE=%s %s %s 2>&1',
            escapeshellarg($this->repositoryRoot()),
            escapeshellarg($tree ?? $this->repositoryRoot()),
            escapeshellarg(PHP_BINARY),
            escapeshellarg(self::TOOL),
        );

        exec($command, $output, $status);

        $this->assertSame(0, $status, "the census did not run:\n" . implode("\n", $output));

        $lines = array_values(array_filter($output, static fn (string $line): bool => str_contains($line, "\t")));
        sort($lines);

        return $lines;
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->sandbox . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $contents);
    }

    private function removeSandbox(): void
    {
        if (!is_dir($this->sandbox)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->sandbox, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        ) as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->sandbox);
    }
}
