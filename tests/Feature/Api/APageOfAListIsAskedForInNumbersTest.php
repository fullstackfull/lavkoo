<?php

namespace Tests\Feature\Api;

use App\Enums\PagedList;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsApiAddressSchema;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * One page of a list is asked for in numbers, and the nine rule sets that asked for nothing.
 *
 * `'limit' => 'required'` and `'offset' => 'required'` say that the two fields must BE there and nothing at all about what they may hold,
 * and nine rule sets in the REST API said exactly that before handing both to `->paginate($request['limit'], ['*'], 'page', $request['offset'])`.
 * In this application `offset` is the paginator's fourth argument, so it is the page NUMBER.
 *
 * Measured end to end on `/api/v1/customer/wallet/list` as a signed-in customer, on the tree before the fix: `limit=banana` was
 * `TypeError: Unsupported operand types: string * int`, `offset=banana` was `string - int`, and `limit=-5` was
 * `QueryException: near "offset": syntax error` -- Laravel's `limit()` drops a negative instead of applying it, which leaves
 * `select * from ... offset 0`, a statement neither MySQL nor SQLite will parse. A TypeError is an `Error` and not an `Exception`, so no
 * `catch (Exception)` in the controller sees one: all three were a 500 to a device. `limit=0` and `offset=-3` answered 200 while echoing
 * the figure they had not used.
 *
 * ## What is driven and what is asked
 *
 * The two customer v1 lists are driven as a real request, through the `api` guard, for every one of those five inputs and for the paging
 * both apps really send. The other seven rule sets are the same two fields asked through the same two constants, and they are covered the
 * way their own routes can be covered without seven guards' worth of fixture: the constants are asked of a real `Validator`, and every one
 * of the nine call sites is read to confirm it names the constant rather than a rule of its own. That is the same split
 * `ADeliveryFigureIsNeverBelowZeroTest` makes, and for the same reason.
 */
class APageOfAListIsAskedForInNumbersTest extends TestCase
{
    use BuildsApiAddressSchema;
    use BuildsWalletAndVendorLedgerSchema;
    use RestoresLanguageFiles;

    /** The nine rule sets, as `file => how many of them that file holds`. */
    private const CALL_SITES = [
        'app/Http/Controllers/RestAPI/v1/UserWalletController.php' => 1,
        'app/Http/Controllers/RestAPI/v1/UserLoyaltyController.php' => 1,
        'app/Http/Controllers/RestAPI/v1/ChatController.php' => 1,
        'app/Http/Controllers/RestAPI/v2/seller/ChatController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/ChatController.php' => 1,
        'app/Http/Controllers/RestAPI/v2/delivery_man/ChatController.php' => 1,
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php' => 2,
        'app/Http/Controllers/RestAPI/v2/delivery_man/WithdrawController.php' => 1,
    ];

    private const WALLET_LIST = '/api/v1/customer/wallet/list';

    private const LOYALTY_LIST = '/api/v1/customer/loyalty/list';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCustomerLedgerTables();
        $this->useThrowawayPassportKeys();
        DB::table('business_settings')->insert([
            ['type' => 'wallet_status', 'value' => json_encode(1)],
            ['type' => 'loyalty_point_status', 'value' => json_encode(1)],
        ]);

        $this->customer = User::findOrFail($this->makeCustomer(['wallet_balance' => 10.0, 'loyalty_point' => 10.0])->id);
        DB::table('wallet_transactions')->insert([
            'user_id' => $this->customer->id, 'transaction_id' => 'aaaaaaaa-0000-4000-8000-000000000001', 'credit' => 10, 'debit' => 0,
            'admin_bonus' => 0, 'balance' => 10, 'transaction_type' => 'add_fund', 'reference' => 'top-up',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('loyalty_point_transactions')->insert([
            'user_id' => $this->customer->id, 'transaction_id' => 'bbbbbbbb-0000-4000-8000-000000000001', 'credit' => 10, 'debit' => 0,
            'balance' => 10, 'transaction_type' => 'order_place', 'reference' => '1001', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function theTwoCustomerLists(): array
    {
        return [
            'the wallet list' => [self::WALLET_LIST],
            'the loyalty list' => [self::LOYALTY_LIST],
        ];
    }

    #[DataProvider('theTwoCustomerLists')]
    public function test_a_word_as_the_page_size_is_refused_and_not_a_type_error(string $list): void
    {
        $this->assertSame(['limit'], $this->refusedBy($list, size: 'banana', page: '1'));
    }

    #[DataProvider('theTwoCustomerLists')]
    public function test_a_word_as_the_page_is_refused_and_not_a_type_error(string $list): void
    {
        $this->assertSame(['offset'], $this->refusedBy($list, size: '10', page: 'banana'));
    }

    #[DataProvider('theTwoCustomerLists')]
    public function test_a_page_size_below_zero_is_refused_and_not_a_broken_statement(string $list): void
    {
        $this->assertSame(['limit'], $this->refusedBy($list, size: '-5', page: '1'));
    }

    #[DataProvider('theTwoCustomerLists')]
    public function test_a_page_of_no_rows_is_refused_rather_than_answered_as_fifteen(string $list): void
    {
        $this->assertSame(['limit'], $this->refusedBy($list, size: '0', page: '1'));
    }

    #[DataProvider('theTwoCustomerLists')]
    public function test_a_page_below_zero_is_refused_rather_than_answered_as_page_one(string $list): void
    {
        $this->assertSame(['offset'], $this->refusedBy($list, size: '10', page: '-3'));
    }

    #[DataProvider('theTwoCustomerLists')]
    public function test_the_paging_both_apps_really_send_is_still_answered(string $list): void
    {
        foreach ([['10', '1'], ['100', '1'], ['10', '2'], ['1', '1']] as [$size, $page]) {
            $answer = $this->answerTo($list, size: $size, page: $page);

            $answer->assertOk();
            $this->assertSame((int) $size, $answer->json('limit'), 'the page size the app asked for, at ' . $list . '?limit=' . $size . '&offset=' . $page);
            $this->assertSame((int) $page, $answer->json('offset'), 'the page the app asked for, at ' . $list . '?limit=' . $size . '&offset=' . $page);
        }
    }

    #[DataProvider('theTwoCustomerLists')]
    public function test_a_list_asked_for_with_no_paging_at_all_is_still_refused(string $list): void
    {
        $this->actingAs($this->customer, 'api');

        $this->assertSame(
            ['limit', 'offset'],
            array_column((array) ($this->getJson($list)->json('errors') ?? []), 'code'),
            'the question these routes already answered: `required` is unchanged',
        );
    }

    /** @return array<string, array{list<string>, string}> */
    public static function theTwoRuleSets(): array
    {
        return [
            'the page size' => [PagedList::SIZE_RULES, 'limit'],
            'the page number' => [PagedList::PAGE_RULES, 'offset'],
        ];
    }

    #[DataProvider('theTwoRuleSets')]
    public function test_the_rule_set_the_other_seven_routes_ask_refuses_a_word_and_a_figure_below_one(array $rules, string $field): void
    {
        foreach (['banana', '-5', '0', '1.5', ''] as $sent) {
            $this->assertNotEmpty(
                $this->whatTheRuleSetRefuses(rules: [$field => $rules], sent: [$field => $sent]),
                'the rule set took ' . var_export($sent, true) . ' for ' . $field,
            );
        }

        foreach (['1', '10', '100'] as $sent) {
            $this->assertSame(
                [],
                $this->whatTheRuleSetRefuses(rules: [$field => $rules], sent: [$field => $sent]),
                'the rule set refused ' . $sent . ' for ' . $field . ', which both apps send',
            );
        }
    }

    public function test_the_rule_sets_name_no_ceiling_on_a_page(): void
    {
        foreach ([PagedList::SIZE_RULES, PagedList::PAGE_RULES] as $rules) {
            foreach ($rules as $rule) {
                $this->assertStringStartsNotWith(
                    'max:',
                    $rule,
                    'a ceiling on how much of a list a device may pull is a product decision, and inventing one here would refuse what '
                    . 'the apps send today',
                );
            }
        }
    }

    public function test_every_one_of_the_nine_rule_sets_asks_through_the_one_constant(): void
    {
        $root = dirname(__DIR__, 3);

        foreach (self::CALL_SITES as $file => $expected) {
            $source = file_get_contents($root . '/' . $file);
            $this->assertIsString($source, $file . ' could not be read');

            $this->assertSame(
                $expected,
                substr_count($source, "'limit' => PagedList::SIZE_RULES,"),
                $file . ' does not ask the page size through PagedList::SIZE_RULES as many times as it pages',
            );
            $this->assertSame(
                $expected,
                substr_count($source, "'offset' => PagedList::PAGE_RULES,"),
                $file . ' does not ask the page through PagedList::PAGE_RULES as many times as it pages',
            );
            $this->assertStringNotContainsString(
                "'limit' => 'required'",
                $source,
                $file . ' still asks for a page size without saying what it may hold',
            );
            $this->assertStringNotContainsString(
                "'offset' => 'required'",
                $source,
                $file . ' still asks for a page without saying what it may hold',
            );
        }
    }

    public function test_no_other_route_asks_for_paging_without_a_bound(): void
    {
        $root = dirname(__DIR__, 3);
        $found = [];
        // The one file that may hold the old sentence is the one that records it: PagedList's docblock quotes what the nine rule sets
        // used to say, and reading its own documentation as a call site would make this sweep report the fix.
        $theFileThatRecordsTheOldSentence = 'app/Enums/PagedList.php';

        foreach (['app', 'Modules'] as $tree) {
            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $relative = substr($file->getPathname(), strlen($root) + 1);
                if ($relative === $theFileThatRecordsTheOldSentence) {
                    continue;
                }

                $source = file_get_contents($file->getPathname()) ?: '';
                if (str_contains($source, "'limit' => 'required'") || str_contains($source, "'offset' => 'required'")) {
                    $found[] = $relative;
                }
            }
        }

        sort($found);

        $this->assertSame(
            [],
            $found,
            "These rule sets ask for paging and say nothing about what it may hold, which is the 500 this test exists for:\n  "
            . implode("\n  ", $found),
        );
    }

    /** @return list<string> the fields a real Validator refuses */
    private function whatTheRuleSetRefuses(array $rules, array $sent): array
    {
        return array_keys(Validator::make($sent, $rules)->errors()->getMessages());
    }

    /** @return list<string> the `code` of each refusal the route answers */
    private function refusedBy(string $list, string $size, string $page): array
    {
        $answer = $this->answerTo($list, size: $size, page: $page);

        $answer->assertOk();

        return array_column((array) ($answer->json('errors') ?? []), 'code');
    }

    private function answerTo(string $list, string $size, string $page): TestResponse
    {
        $this->actingAs($this->customer, 'api');

        return $this->getJson($list . '?limit=' . $size . '&offset=' . $page);
    }
}
