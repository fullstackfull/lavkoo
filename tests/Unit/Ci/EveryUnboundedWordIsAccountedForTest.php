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
        'app/Http/Requests/Admin/PaymentMethodUpdateRequest.php' => [
            'profile_id' => 'the number PayTabs gives a merchant, sent to PayTabs with every payment. It has nothing to do with the public '
                . 'pages of the shop, whose own profile_id is the bounded twin',
        ],
        'app/Services/SellerAutomation/SellerAutomationRuleService.php' => [
            'action' => 'the registry is the bound, three lines later: $this->registry->action($base[\'action\']) and a ValidationException '
                . 'when it answers null. The actions are a plugin registry, so `in:` could not name them without a second copy',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooReconciliationController.php' => [
            'channel' => 'a reconciliation FILTER over postings already written; narrowing it to the channels currently connectable would '
                . 'hide rows posted under a channel since removed, which is the opposite of what a reconciliation is for',
        ],
        // The two seller KYC `document_type` entries were here, excused because the required documents differ per market. That
        // reading was wrong, and this register is where it was wrong: a market naming its own documents is an argument for taking
        // the vocabulary FROM that market's own list, not for taking any word at all. `overallStatus()` groups the seller's
        // documents by this exact string, so one filed as `Identity` was stored, shown, approvable -- and invisible to the gate,
        // leaving the seller unverified with every document approved. Closed: both submit paths now ask
        // SellerVerificationService::documentTypeRule(), which is Rule::in over `kyc_required_documents` (the column's width
        // alone where the operator requires nothing), and the vendor form offers that list instead of suggesting it. Driven by
        // Tests\Feature\Security\AKycDocumentIsFiledUnderATypeTheGateCanReadTest.
        'app/Http/Controllers/Admin/ThirdParty/DeliverySyriaController.php' => [
            'platform' => 'the courier\'s own platform identifier, sent to the courier beside hub_id, delivery_type_id and packaging_id, all '
                . 'nullable|string|max:100. The bounded twin, MetaAppIntegrationController\'s android,ios, is an app store',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooOutboxController.php' => [
            'reason' => 'a note the operator types when settling a posting by hand, min:3 and max:500. A five-hundred-character free text '
                . 'is not a vocabulary',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/UnsentSaleController.php' => [
            'reason' => 'the words a person gives for letting a till sale go, min:3 and max:300, kept in the audit line and branched on '
                . 'nowhere. It is a sentence and not a vocabulary',
        ],
        'app/Http/Controllers/Admin/Marketplace/ReturnLogisticsController.php' => [
            'reason' => 'a return\'s own free reason on return_authorizations, nullable|string|max:120 -- not stock_movements.reason, which '
                . 'is the column the bounded twin writes',
        ],
        'app/Http/Controllers/Admin/Accounting/OdooMappingController.php' => [
            'sales_channel' => 'the channel a posting rule applies to, kept for the remote ledger. Its sibling in the same rule set, '
                . 'fact_kind, IS bounded over two OdooAccountMapping constants, which is what a closed vocabulary looks like here',
            'currency' => 'the currency the same rule is narrowed to. A rule narrowed to a code no fact carries matches none of them, so the '
                . 'general rule answers or the fact is reported as odoo_account_not_mapped and nothing is posted. The bounded twin is the '
                . 'currency of a pay-later provider\'s terms, which decides what a customer is offered',
        ],
        'app/Http/Controllers/Admin/Marketplace/PurchaseOrderController.php' => [
            'currency' => 'the currency a SUPPLIER is paid in, which may be one no shop of ours sells in, so our list is not its vocabulary. '
                . 'A code the platform has no rate for gives no converted cost: LastPurchaseOrderCost answers null. The bounded twin is '
                . 'the currency of a pay-later provider\'s terms',
        ],
        'app/Http/Controllers/Admin/Commerce/CampaignController.php' => [
            'page' => 'the page a campaign dresses. The rule bounds its length and the handler, a few lines below it, refuses a page the shop '
                . 'does not serve in words of its own (servablePageSlugs()). The bounded twin, the campaign draft of the platform admin app, '
                . 'asks for one of the same pages inside its rule',
        ],
        'app/Http/Requests/API/v1/SupportTicketRequest.php' => [
            'type' => 'a ticket\'s own category word from the customer app, branched on nowhere; the admin view shows it as '
                . 'translate(str_replace(\'_\', \' \', $ticket[\'type\'])). The bounded twins are a login channel and an image slot',
        ],
        'app/Http/Controllers/Admin/Fulfillment/OtoParcelController.php' => [
            'place' => 'the number OTO gives a place, compared with the places of the account; 40 characters at most',
        ],
        'app/Http/Controllers/Admin/Marketplace/PaymentRoutingController.php' => [
            'country' => 'a country or a list of them in the words of a routing rule, 120 characters at most; the rule is refused when it names no country',
        ],
        'app/Http/Controllers/Admin/Odoo/Expenses/ExpenseSettingsController.php' => [
            'reason' => 'what a person writes about a choice of the expenses, 500 characters at most',
        ],
        'app/Http/Controllers/RestAPI/v1/CustomerController.php' => [
            'country' => 'the country of an address as the app sends it, 191 characters at most, which is its column; the address service reads which country it is',
        ],
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => [
            'country' => 'the same field as in the app, for a customer written at the till of a seller, 191 characters at most',
        ],
        'app/Http/Controllers/Web/UserProfileController.php' => [
            'country' => 'the same field as in the app, for the address book of the website, 191 characters at most',
        ],
        'app/Http/Requests/Admin/Geography/FileOfPlacesRequest.php' => [
            'source' => 'where a file of places is from, in the words of a person, 120 characters at most',
        ],
        'app/Http/Requests/Admin/Geography/PlaceAddRequest.php' => [
            'reason' => 'why a place is added, in the words of a person, 500 characters at most',
        ],
        'app/Http/Requests/Admin/HelpTopicAddRequest.php' => [
            'question' => 'a question of the help page, written by the administration and by nobody else',
            'answer' => 'the answer to that question, written by the administration as long as it has to be',
        ],
        'app/Http/Requests/Admin/Payments/MoveRequest.php' => [
            'market' => 'only a market the employee holds is taken, any other answers 404',
            'merchant' => 'the number a provider gives a merchant, sent to that provider, 120 characters at most',
        ],
        'app/Http/Requests/Admin/Payments/PayPlanMarkRequest.php' => [
            'source' => 'where a person read the plan of a lender, in their words, 500 characters at most',
        ],
        'app/Http/Requests/Admin/Payments/PayPlanPaperRequest.php' => [
            'source' => 'where a person read the paper of a lender, in their words, 500 characters at most',
        ],
        'app/Http/Requests/Admin/Payments/PlacesRequest.php' => [
            'market' => 'only a market the employee holds is taken, any other answers 404',
        ],
        'app/Http/Requests/Admin/Payments/PreviewRequest.php' => [
            'market' => 'only a market the employee holds is taken, any other answers 404',
        ],
        'app/Http/Requests/Admin/Payments/ProvedCountryRequest.php' => [
            'source' => 'where a person read that the provider serves the country, 500 characters at most',
        ],
        'app/Services/Fulfillment/Centre/OrderToTry.php' => [
            'choice' => 'the account and the service of a made-up parcel, read and never kept',
        ],
    ];

    /**
     * @var array<string, array<string, string>> path => field => what is wrong, and where it is being closed
     */
    private const STILL_A_DEFECT = [
        // The payment-method `gateway` was here, the last of the three. Closed: the list is attached to its own field and
        // derived from GlobalConstant::configurablePaymentGateways(), so a word the screen does not configure is refused --
        // and the dead read that answered a 500 from inside rules() before any rule could is gone. See
        // Tests\Unit\Ci\NoRuleBoundsAFieldByItsPositionTest, the census for the shape itself.
        // The clearance setup's `discount_type` was here. Closed: all three writers of the column -- both panels'
        // ClearanceSaleSetupRequest and the seller API route that validated nothing -- now ask Rule::in over
        // StockClearanceSetup::DISCOUNT_TYPES, and the activation guard asks `!= 'flat'` the way its own write side asks.
        // The admin stock-adjustment `reason` was here. Closed: `adjust()` now asks the same
        // `in:` over `StockMovement::REASONS` that the seller app's twin has always asked, so the net no longer reports it.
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
