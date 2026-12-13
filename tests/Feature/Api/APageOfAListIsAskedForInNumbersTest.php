<?php

namespace Tests\Feature\Api;

use App\Enums\PagedList;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
 * both apps really send. The other rule sets are the same two fields asked through the same two constants, and they are covered the
 * way their own routes can be covered without that many guards' worth of fixture: the constants are asked of a real `Validator`, and every
 * one of the call sites is read to confirm it names the constant rather than a rule of its own. That is the same split
 * `ADeliveryFigureIsNeverBelowZeroTest` makes, and for the same reason.
 *
 * ## The four chat lists, added 2026-12-12
 *
 * Each of the four chat controllers holds TWO paging methods, and the nine rule sets above are the message list of each. The chat `list()`
 * in the same file asked for nothing, and then did `array_slice($ids, $request->offset - 1, $request->limit)` (v1, v2/delivery_man,
 * v3/seller) or `->paginate($request->limit, ['*'], 'page', $request->offset)` (v2/seller). Measured on the real
 * `/api/v1/customer/chat/list/delivery-man`, before this commit:
 *
 * | sent | answered |
 * | --- | --- |
 * | `offset=banana` | `TypeError: Unsupported operand types: string - int` at ChatController.php:57 -- a 500 |
 * | `limit=banana` | `TypeError: array_slice(): Argument #3 ($length) must be of type ?int, string given` -- a 500 |
 * | no paging at all | 200, and `array_slice($ids, -1, null)`: the LAST chat, to a caller asking for the first page |
 * | `limit=-5`, `limit=0`, `offset=-3` | 200, each echoing the figure it had not used |
 *
 * `CALL_SITES` is why this test did not already catch them: while those four files read `1` the count was satisfied by the message list
 * alone. They read `2` now. The chat list is driven on the same `auth:api` guard as the two customer lists; its refusal is a 403, which is
 * what the message list of the same controller answers, and not the wallet list's 200.
 *
 * `test_no_other_route_asks_for_paging_without_a_bound` did not catch them either, and still cannot: it sweeps for the OLD SENTENCE
 * `'limit' => 'required'`, and a method with no rule set at all matches nothing. Sweeping instead for every method that READS
 * `$request->offset` or `$request->limit` and names no bound reports 70 methods across `app` and `Modules` -- product lists, coupon
 * usage limits, barcode label counts, several senses of the word `limit` that are not paging at all. That is a family of its own and wants
 * a census with reasons, the way `which_posted_figures_no_rule_set_names.php` has one; it is the next task, not a widening of this sweep.
 */
class APageOfAListIsAskedForInNumbersTest extends TestCase
{
    use BuildsApiAddressSchema;
    use BuildsWalletAndVendorLedgerSchema;
    use RestoresLanguageFiles;

    /**
     * The thirteen rule sets, as `file => how many of them that file holds`. Each of the four chat controllers reads `2`, and that
     * figure is the whole point of the count: while it read `1` the chat list of the same file asked for nothing and the map was
     * satisfied by the message list alone.
     */
    private const CALL_SITES = [
        'app/Http/Controllers/RestAPI/v1/UserWalletController.php' => 1,
        'app/Http/Controllers/RestAPI/v1/UserLoyaltyController.php' => 1,
        'app/Http/Controllers/RestAPI/v1/ChatController.php' => 2,
        'app/Http/Controllers/RestAPI/v2/seller/ChatController.php' => 2,
        'app/Http/Controllers/RestAPI/v3/seller/ChatController.php' => 2,
        'app/Http/Controllers/RestAPI/v2/delivery_man/ChatController.php' => 2,
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php' => 2,
        'app/Http/Controllers/RestAPI/v2/delivery_man/WithdrawController.php' => 1,
    ];

    private const WALLET_LIST = '/api/v1/customer/wallet/list';

    private const LOYALTY_LIST = '/api/v1/customer/loyalty/list';

    /**
     * The third driven list, and the one this test did not cover while the count above read `1`. `delivery-man` is the simpler of
     * its two types: it reads no admin thread, so an empty `chattings` answers 200 with `total_size` 0.
     */
    private const CHAT_LIST = '/api/v1/customer/chat/list/delivery-man';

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
        Schema::create('chattings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->boolean('seen_by_customer')->default(false);
            $table->timestamps();
        });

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

    public function test_every_rule_set_that_pages_asks_through_the_one_constant(): void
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

    /**
     * The five figures measured against `array_slice($ids, $request->offset - 1, $request->limit)`, which is what the chat list did with
     * them before this rule set, and what it answered:
     *
     * | sent | what the chat list answered |
     * | --- | --- |
     * | `offset=banana` | `TypeError: Unsupported operand types: string - int` -- a 500 |
     * | `limit=banana` | `TypeError: array_slice(): Argument #3 ($length) must be of type ?int, string given` -- a 500 |
     * | `offset` absent | `array_slice($ids, -1, null)`: the LAST chat, to a caller that asked for the first page |
     * | `offset=0` | the last chat again |
     * | `offset=-3` | a window measured from the end of the list |
     *
     * @return array<string, array{string, string, list<string>}>
     */
    public static function theFiguresThatAreNotAPage(): array
    {
        return [
            'a word as the page size' => ['banana', '1', ['limit']],
            'a word as the page' => ['10', 'banana', ['offset']],
            'a page size below zero' => ['-5', '1', ['limit']],
            'a page of no rows' => ['0', '1', ['limit']],
            'a page below zero' => ['10', '-3', ['offset']],
        ];
    }

    #[DataProvider('theFiguresThatAreNotAPage')]
    public function test_the_chat_list_refuses_the_figures_it_used_to_do_arithmetic_on(string $size, string $page, array $refused): void
    {
        $this->actingAs($this->customer, 'api');

        $answer = $this->getJson(self::CHAT_LIST . '?limit=' . $size . '&offset=' . $page);

        // 403 and not the wallet list's 200: the refusal follows the message list of the same controller, which is this route's own twin.
        $answer->assertForbidden();
        $this->assertSame($refused, array_column((array) ($answer->json('errors') ?? []), 'code'));
    }

    public function test_the_chat_list_still_answers_the_paging_both_apps_really_send(): void
    {
        $this->actingAs($this->customer, 'api');

        foreach ([['10', '1'], ['100', '1'], ['10', '2'], ['1', '1']] as [$size, $page]) {
            $answer = $this->getJson(self::CHAT_LIST . '?limit=' . $size . '&offset=' . $page);

            $answer->assertOk();
            $this->assertSame(0, $answer->json('total_size'), 'an empty inbox is still an answer, at limit=' . $size . '&offset=' . $page);
            // Asserted loosely on purpose: this route echoes `$request->limit` as it arrived, where the wallet list casts to `(integer)`.
            // Casting here would change `"limit":"10"` to `"limit":10` for a device already parsing it, so it is a contract decision and
            // not this rule set's to take.
            $this->assertEquals($size, $answer->json('limit'), 'the page size the app asked for');
            $this->assertEquals($page, $answer->json('offset'), 'the page the app asked for');
        }
    }

    public function test_the_chat_list_asked_for_with_no_paging_at_all_is_refused_rather_than_answered_with_the_last_chat(): void
    {
        $this->actingAs($this->customer, 'api');

        $answer = $this->getJson(self::CHAT_LIST);

        $answer->assertForbidden();
        $this->assertSame(
            ['offset', 'limit'],
            array_column((array) ($answer->json('errors') ?? []), 'code'),
            'with neither field the arithmetic was `null - 1`, which is -1, which is the last chat',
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
