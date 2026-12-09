<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * Every field one validator holds to a list of words while another takes any string is accounted for, with the reason.
 *
 * The sibling of `EveryUnboundedFigureIsAccountedForTest`, for words instead of figures. A figure is unbounded when nothing says what
 * it may hold; a word is unbounded when one place in the tree spells out the vocabulary and another place writing the same column does
 * not. That asymmetry is the evidence: the application itself already says what the column may hold.
 *
 * It is how `refund_requests.status` was found (cfaef273). Both panels had asked `in:pending,approved,rejected,refunded` since 2024;
 * the two routes the seller app calls asked `required`, and `refund_status=banana` was answered 200 with
 * `refund status updated successfully!`, the word written, the line left out of step and the decision pinned at `change_by = seller`.
 *
 * `docs/gcc/tools/which_words_one_side_bounds_alone.php` pairs rule lines by FIELD NAME and reports a field asked for with `in:`,
 * `Rule::in` or `Rule::enum` in one place and with no more than `required`/`nullable`/`sometimes` (plus `string`, `min:`, `max:`) in
 * another. Every hit is a question, not a verdict: the same field name is reused for unrelated columns, a narrower list is sometimes a
 * role rule rather than a vocabulary, and the bound is often in the handler rather than the rule set. So each one below was READ.
 *
 * Two registers, and their union must be exactly what the tool answers:
 *
 *  - `ACCOUNTED_FOR` -- read, and the open side is right. A new entry here needs a reason a later reader can check.
 *  - `STILL_A_DEFECT` -- read, and the open side is wrong. Each names what is wrong, so the register cannot be used to retire a defect
 *    by filing it. When one is fixed its entry comes out, and this test fails until it does.
 */
class EveryUnboundedWordIsAccountedForTest extends TestCase
{
    private const TOOL = 'docs/gcc/tools/which_words_one_side_bounds_alone.php';

    /**
     * @var array<string, array<string, string>> path => field => why the open side is right
     */
    private const ACCOUNTED_FOR = [
        'app/Services/SellerAutomation/SellerAutomationRuleService.php' => [
            'action' => 'the registry is the bound, three lines later: $this->registry->action($base[\'action\']) and a ValidationException '
                . 'when it answers null. The actions are a plugin registry, so `in:` could not name them without a second copy',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooReconciliationController.php' => [
            'channel' => 'a reconciliation FILTER over postings already written; narrowing it to the channels currently connectable would '
                . 'hide rows posted under a channel since removed, which is the opposite of what a reconciliation is for',
        ],
        'app/Http/Controllers/Vendor/Marketplace/SellerVerificationController.php' => [
            'document_type' => 'deliberately open: the form is <input list="required-doc-list" maxlength="60">, a datalist of suggestions '
                . 'and not a select, because the documents a market requires differ per market. The bounded twin, BrandClaimDocument::TYPES, '
                . 'is a different and closed vocabulary',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/SellerVerificationController.php' => [
            'document_type' => 'the seller app\'s half of the same screen, open for the same reason: the market names the document',
        ],
        'app/Http/Controllers/Admin/ThirdParty/DeliverySyriaController.php' => [
            'platform' => 'the courier\'s own platform identifier, sent to the courier beside hub_id, delivery_type_id and packaging_id, all '
                . 'nullable|string|max:100. The bounded twin, MetaAppIntegrationController\'s android,ios, is an app store',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooOutboxController.php' => [
            'reason' => 'a note the operator types when settling a posting by hand, min:3 and max:500. A five-hundred-character free text '
                . 'is not a vocabulary',
        ],
        'app/Http/Controllers/Admin/Marketplace/ReturnLogisticsController.php' => [
            'reason' => 'a return\'s own free reason on return_authorizations, nullable|string|max:120 -- not stock_movements.reason, which '
                . 'is the column the bounded twin writes',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooMappingController.php' => [
            'sales_channel' => 'the channel a posting rule applies to, kept for the remote ledger. Its sibling in the same rule set, '
                . 'fact_kind, IS bounded over two OdooAccountMapping constants, which is what a closed vocabulary looks like here',
        ],
        'app/Http/Requests/Admin/LoginSetupRequest.php' => [
            'type' => 'the handler is the bound: if ($request[\'type\'] == \'admin_login_url\' || ... \'employee_login_url\') wraps the only '
                . 'write, so an unknown word writes nothing. It also says nothing, which is a wart and not a data defect',
        ],
        'app/Http/Requests/Admin/AnalyticsRequest.php' => [
            'type' => 'the rule never runs: nothing in the three repositories references AnalyticsRequest -- grep finds only its own class '
                . 'declaration. Dead code, and a candidate for deletion rather than for a bound',
        ],
        'app/Http/Requests/API/v1/SupportTicketRequest.php' => [
            'type' => 'a ticket\'s own category word from the customer app, branched on nowhere; the admin view shows it as '
                . 'translate(str_replace(\'_\', \' \', $ticket[\'type\'])). The bounded twins are a login channel and an image slot',
        ],
    ];

    /**
     * @var array<string, array<string, string>> path => field => what is wrong, and where it is being closed
     */
    private const STILL_A_DEFECT = [
        'app/Http/Requests/Admin/PaymentMethodUpdateRequest.php' => [
            'gateway' => 'the 36-name Rule::in beside it is a bare ARRAY ELEMENT, so it bounds an attribute named 0 that no request '
                . 'carries: measured, the validator holds rules for ["gateway", 0, "mode"] and gateway=banana is accepted. The list has '
                . 'never refused anything. Not a straight attach: DEFAULT_PAYMENT_GATEWAYS holds mtn_cash, which that literal omits',
        ],
        'app/Http/Requests/Admin/ClearanceSaleSetupRequest.php' => [
            'discount_type' => 'the setup form offers two radios, flat and product_wise. An unknown word makes the two readers disagree: '
                . 'StockClearanceProductService asks != \'flat\' and treats it as product-wise, while ProductService\'s '
                . 'validateStockClearanceProductDiscount asks == \'product_wise\' and SKIPS the guard that refuses a flat per-product '
                . 'discount above the lowest variation price -- the negative selling price closed from the size side in 70f2c0f0',
        ],
        'app/Http/Controllers/Admin/Marketplace/InventoryAdjustmentController.php' => [
            'reason' => 'index() hands the blade StockMovement::REASONS and the form is a CLOSED select over exactly those seven, while '
                . 'adjust() validates required|string|max:60 and writes stock_movements.reason. The seller app\'s twin over the same column '
                . 'asks in: over the same list',
        ],
    ];

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = sys_get_temp_dir() . '/gcc-words-' . getmypid();
        $this->removeSandbox();
    }

    protected function tearDown(): void
    {
        $this->removeSandbox();

        parent::tearDown();
    }

    public function test_the_tool_answers_the_two_registers_and_nothing_else(): void
    {
        $reported = $this->askTheNet();
        $registered = [];

        foreach ([self::ACCOUNTED_FOR, self::STILL_A_DEFECT] as $register) {
            foreach ($register as $file => $fields) {
                foreach (array_keys($fields) as $field) {
                    $registered[] = $file . "\t" . $field;
                }
            }
        }

        sort($registered);

        $this->assertSame(
            $registered,
            $reported,
            "The census and the registers disagree.\n\nReported and in neither register (read the pair, then account for it or fix it):\n  "
            . implode("\n  ", array_diff($reported, $registered))
            . "\n\nRegistered and no longer reported (the word was bounded, renamed or removed: take the entry out):\n  "
            . implode("\n  ", array_diff($registered, $reported)),
        );
    }

    public function test_no_field_is_in_both_registers(): void
    {
        $both = [];

        foreach (self::STILL_A_DEFECT as $file => $fields) {
            foreach (array_keys($fields) as $field) {
                if (isset(self::ACCOUNTED_FOR[$file][$field])) {
                    $both[] = $file . "\t" . $field;
                }
            }
        }

        $this->assertSame([], $both, "A field is both excused and a defect, which says nothing:\n  " . implode("\n  ", $both));
    }

    public function test_every_file_in_the_registers_is_still_in_the_tree(): void
    {
        $gone = [];

        foreach ([self::ACCOUNTED_FOR, self::STILL_A_DEFECT] as $register) {
            foreach (array_keys($register) as $file) {
                if (!is_file($this->repositoryRoot() . '/' . $file)) {
                    $gone[] = $file;
                }
            }
        }

        $this->assertSame([], $gone, "A register entry names a file that is not there:\n  " . implode("\n  ", $gone));
    }

    public function test_every_reason_says_something(): void
    {
        foreach ([self::ACCOUNTED_FOR, self::STILL_A_DEFECT] as $register) {
            foreach ($register as $file => $fields) {
                foreach ($fields as $field => $reason) {
                    $this->assertGreaterThan(
                        60,
                        strlen($reason),
                        $file . "'s " . $field . ' is accounted for by a reason too short to be one',
                    );
                }
            }
        }
    }

    public function test_the_net_still_finds_a_word_one_side_bounds_alone(): void
    {
        $this->write('app/Http/Requests/BoundingRequest.php', <<<'PHP'
        <?php

        class BoundingRequest extends FormRequest
        {
            public function rules(): array
            {
                return [
                    'payout_status' => 'required|in:held,sent,returned',
                ];
            }
        }
        PHP);

        $this->write('app/Http/Controllers/OpenController.php', <<<'PHP'
        <?php

        class OpenController
        {
            public function store(Request $request)
            {
                $request->validate([
                    'payout_status' => 'required|string|max:40',
                ]);
            }
        }
        PHP);

        $this->assertSame(
            ["app/Http/Controllers/OpenController.php\tpayout_status"],
            $this->askTheNet(tree: $this->sandbox),
            'the net did not report a word bounded in one place and open in another, so its silence over the real tree proves nothing',
        );
    }

    public function test_the_net_does_not_report_a_word_the_same_file_bounds_elsewhere(): void
    {
        $this->write('app/Http/Requests/BoundingRequest.php', <<<'PHP'
        <?php

        class BoundingRequest extends FormRequest
        {
            public function rules(): array
            {
                return [
                    'payout_status' => 'required|in:held,sent,returned',
                ];
            }
        }
        PHP);

        $this->write('app/Http/Requests/TwoStepRequest.php', <<<'PHP'
        <?php

        class TwoStepRequest extends FormRequest
        {
            public function rules(): array
            {
                return [
                    'payout_status' => 'required',
                ];
            }

            public function after(): array
            {
                return [function (Validator $validator) {
                    $validation = [
                        'payout_status' => 'required|in:held,sent,returned',
                    ];
                }];
            }
        }
        PHP);

        $this->assertSame(
            [],
            $this->askTheNet(tree: $this->sandbox),
            'the net reported a file that bounds the word in its own after() validator -- the shape of Admin\SMSModuleUpdateRequest, which '
            . 'is why the same-file rule exists; without it the answer over the real tree carries a false positive',
        );
    }

    /** @return list<string> the `path<TAB>field` lines the tool reports for its open side, sorted */
    private function askTheNet(?string $tree = null): array
    {
        $command = sprintf(
            'cd %s && TREE=%s %s %s --lines 2>&1',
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
