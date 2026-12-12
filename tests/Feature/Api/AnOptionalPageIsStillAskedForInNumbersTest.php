<?php

namespace Tests\Feature\Api;

use App\Enums\PagedList;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A page asked for in numbers on the fourteen routes that never asked for one at all.
 *
 * `APageOfAListIsAskedForInNumbersTest` covers the rule sets that said `'limit' => 'required'` and nothing else: the field had to BE
 * there, and what it held was the paginator's problem. These fourteen methods are the other case. They have no rule set anywhere -- no
 * inline validator, no FormRequest, nothing on the route -- and hand `$request['limit']` and `$request['offset']` straight to
 * `->paginate()`:
 *
 *   v2/delivery_man/DeliveryManController  get_all_notification(), review_list()
 *   v3/seller/CouponController             list()
 *   v3/seller/DeliveryManCashCollectController  list()
 *   v3/seller/DeliveryManController        earning(), list(), order_list(), reviews()
 *   v3/seller/DeliverymanWithdrawController     list()
 *   v3/seller/POSController                product_list()
 *   v3/seller/ProductController            review_list(), top_delivery_man()
 *   Web/WebController                      getShopReviewList(), review_list_product()
 *
 * ## Why `nullable` and not `required`
 *
 * The nine above could ask `required` because `required` was already what they asked. These fourteen never did, and
 * `Builder::paginate($perPage = null, $columns, $pageName, $page = null)` answers a caller that sends neither field: `$perPage` falls
 * through `?: $this->model->getPerPage()` to fifteen and `$page` through `?: Paginator::resolveCurrentPage()` to one. A call with no
 * paging has worked since the first commit, so `required` here would not be a bound on a figure -- it would be a new demand on every
 * device already calling these routes. The test below drives that case and asserts it still answers.
 *
 * ## What is driven and what is asked
 *
 * `/api/v3/seller/coupon/list` is driven as a real request, with a bearer token through the real `seller_api_auth` and `seller_can`
 * middleware, on the world `BuildsCouponOwnershipWorld` already builds for `SellerAppCouponOwnershipTest`. Measured on the tree before
 * this commit, as a signed-in vendor:
 *
 * | sent | answered |
 * | --- | --- |
 * | `limit=banana` | `TypeError: Unsupported operand types: string * int` at Query/Builder.php:3146 -- a 500 |
 * | `offset=banana` | `TypeError: Unsupported operand types: string - int`, same line -- a 500 |
 * | `limit=-5` | `QueryException: near "offset": syntax error`, on `... order by "created_at" desc offset 0` -- a 500 |
 * | `limit=0` | 200, `"limit":"0"`, fifteen rows |
 * | `offset=-3` | 200, `"offset":"-3"`, page one |
 * | `limit=2.5` | 200, `"limit":"2.5"`, fifteen rows |
 * | nothing sent | 200, fifteen rows of page one |
 *
 * Laravel's `Builder::forPage($page, $perPage)` is where all three 500s happen: it computes `($page - 1) * $perPage` and then
 * `->limit($perPage)`, and `limit()` drops a negative value instead of applying it, which leaves the bare `OFFSET` above -- a statement
 * neither SQLite nor MySQL will parse. A TypeError is an `Error` and not an `Exception`, so no `catch (Exception)` in these controllers
 * sees one.
 *
 * `nothing sent` was already green on the unfixed tree. That is the measurement this commit is built on, and the reason the pair is
 * `nullable`.
 *
 * The other thirteen are the same two fields through the same two constants, and they are covered the way their own routes can be covered
 * without thirteen guards' worth of fixture: the constants are asked of a real `Validator`, and every one of the fourteen call sites is
 * read to confirm it names the constant rather than a rule of its own. That is the split `APageOfAListIsAskedForInNumbersTest` and
 * `ADeliveryFigureIsNeverBelowZeroTest` both make, and for the same reason.
 */
class AnOptionalPageIsStillAskedForInNumbersTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    /** The fourteen call sites, as `file => how many of them that file holds`. */
    private const CALL_SITES = [
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php' => 2,
        'app/Http/Controllers/RestAPI/v3/seller/CouponController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/DeliveryManCashCollectController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/DeliveryManController.php' => 4,
        'app/Http/Controllers/RestAPI/v3/seller/DeliverymanWithdrawController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => 2,
        'app/Http/Controllers/Web/WebController.php' => 2,
    ];

    private const COUPON_LIST = '/api/v3/seller/coupon/list';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        $this->withoutTheShellMiddleware();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{array<string, string>, list<string>}> */
    public static function theFiguresThatAreNotAPage(): array
    {
        return [
            'a word as the page size' => [['limit' => 'banana', 'offset' => '1'], ['limit']],
            'a word as the page' => [['limit' => '10', 'offset' => 'banana'], ['offset']],
            'a page size below zero' => [['limit' => '-5', 'offset' => '1'], ['limit']],
            'a page of no rows' => [['limit' => '0', 'offset' => '1'], ['limit']],
            'a page below zero' => [['limit' => '10', 'offset' => '-3'], ['offset']],
            'a fraction of a page' => [['limit' => '2.5', 'offset' => '1'], ['limit']],
        ];
    }

    #[DataProvider('theFiguresThatAreNotAPage')]
    public function test_the_coupon_list_refuses_a_figure_that_is_not_a_page(array $sent, array $refused): void
    {
        $answer = $this->listCouponsWith($sent);

        $answer->assertForbidden();
        $this->assertSame($refused, array_column((array) ($answer->json('message') ?? []), 'code'));
    }

    public function test_the_coupon_list_asked_for_with_no_paging_at_all_still_answers(): void
    {
        $answer = $this->listCouponsWith([]);

        // The whole reason these fourteen ask `nullable` and not `required`: this call has worked since the first commit.
        $answer->assertOk();
        $this->assertIsArray($answer->json('coupons'), 'a list with no paging asked for is still a list');
        $this->assertNull($answer->json('limit'), 'the route echoes what arrived, and nothing arrived');
        $this->assertNull($answer->json('offset'));
    }

    public function test_the_coupon_list_still_answers_the_paging_the_app_really_sends(): void
    {
        foreach ([['50', '1'], ['10', '1'], ['10', '2'], ['1', '1']] as [$size, $page]) {
            $answer = $this->listCouponsWith(['limit' => $size, 'offset' => $page]);

            $answer->assertOk();
            $this->assertIsArray($answer->json('coupons'), 'at limit=' . $size . '&offset=' . $page);
            $this->assertEquals($size, $answer->json('limit'), 'the page size the app asked for');
            $this->assertEquals($page, $answer->json('offset'), 'the page the app asked for');
        }
    }

    /** @return array<string, array{list<string>, string}> */
    public static function theTwoRuleSets(): array
    {
        return [
            'the page size' => [PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL, 'limit'],
            'the page' => [PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL, 'offset'],
        ];
    }

    #[DataProvider('theTwoRuleSets')]
    public function test_the_rule_set_the_other_thirteen_ask_refuses_a_word_and_a_figure_below_one(array $rules, string $field): void
    {
        foreach (['banana', '-5', '0', '2.5', '-0.5'] as $sent) {
            $this->assertSame(
                [$field],
                array_keys(Validator::make([$field => $sent], [$field => $rules])->errors()->getMessages()),
                $field . '=' . $sent . ' is not a page and is not refused',
            );
        }
    }

    #[DataProvider('theTwoRuleSets')]
    public function test_the_rule_set_leaves_a_route_that_asks_for_nothing_answering(array $rules, string $field): void
    {
        $this->assertSame(
            [],
            array_keys(Validator::make([], [$field => $rules])->errors()->getMessages()),
            'absent is not a refusal on these fourteen: ' . $field,
        );
        $this->assertSame(
            [],
            array_keys(Validator::make([$field => null], [$field => $rules])->errors()->getMessages()),
            'nor is an explicit null: ' . $field,
        );
    }

    #[DataProvider('theTwoRuleSets')]
    public function test_the_rule_set_still_answers_the_paging_both_apps_send(array $rules, string $field): void
    {
        foreach (['1', '2', '10', '50', '100'] as $sent) {
            $this->assertSame(
                [],
                array_keys(Validator::make([$field => $sent], [$field => $rules])->errors()->getMessages()),
                $field . '=' . $sent . ' is paging an app really sends and must not be refused',
            );
        }
    }

    public function test_the_two_rule_sets_differ_from_the_required_pair_in_exactly_one_word(): void
    {
        $this->assertSame(['nullable', 'integer', 'min:1'], PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL);
        $this->assertSame(['nullable', 'integer', 'min:1'], PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL);
        $this->assertSame(
            array_slice(PagedList::SIZE_RULES, 1),
            array_slice(PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL, 1),
            'the two pairs may differ only in required/nullable: the bound on the figure is one rule for both',
        );
        $this->assertSame(array_slice(PagedList::PAGE_RULES, 1), array_slice(PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL, 1));
    }

    public function test_every_one_of_the_fourteen_call_sites_asks_through_the_one_constant(): void
    {
        $root = dirname(__DIR__, 3);

        foreach (self::CALL_SITES as $file => $expected) {
            $source = file_get_contents($root . '/' . $file);
            $this->assertIsString($source, $file . ' could not be read');

            $this->assertSame(
                $expected,
                substr_count($source, "'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,"),
                $file . ' does not ask the page size through the one constant as many times as it pages without requiring one',
            );
            $this->assertSame(
                $expected,
                substr_count($source, "'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,"),
                $file . ' does not ask the page through the one constant as many times as it pages without requiring one',
            );
        }
    }

    public function test_no_method_hands_an_unbounded_posted_figure_to_a_paginator(): void
    {
        $root = dirname(__DIR__, 3);
        $sinks = [
            '/->paginate\(\s*\$request[-\>\[]/' => 'paginate(limit)',
            '/\'page\',\s*\$request[-\>\[]/' => "paginate(.., 'page', offset)",
            '/array_slice\([^;]*\$request[-\>\[]/' => 'array_slice',
            '/->skip\(\s*\$request[-\>\[]/' => 'skip',
            '/->take\(\s*\$request[-\>\[]/' => 'take',
            '/->offset\(\s*\$request[-\>\[]/' => 'offset',
            '/->limit\(\s*\$request[-\>\[]/' => 'limit',
        ];
        $found = [];

        foreach (['app', 'Modules'] as $tree) {
            /** @var \SplFileInfo $file */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $tree, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $relative = substr($file->getPathname(), strlen($root) + 1);
                $source = file_get_contents($file->getPathname()) ?: '';
                // One method body at a time: a rule set in the file is no bound on a method that does not ask it.
                $parts = preg_split('/\n    (?:public|private|protected)(?: static)? function (\w+)/', $source, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];

                for ($i = 1; $i < count($parts); $i += 2) {
                    $body = $parts[$i + 1] ?? '';
                    $reached = [];

                    foreach ($sinks as $pattern => $label) {
                        if (preg_match($pattern, $body)) {
                            $reached[] = $label;
                        }
                    }

                    if ($reached === [] || $this->namesABound($body)) {
                        continue;
                    }

                    $found[] = $relative . '::' . $parts[$i] . '() -- ' . implode(', ', $reached);
                }
            }
        }

        sort($found);

        $this->assertSame(
            [],
            $found,
            "These methods hand a posted figure to a paginator or a slice with nothing asking what it holds, which is the 500 this test "
            . "exists for:\n  " . implode("\n  ", $found),
        );
    }

    private function namesABound(string $body): bool
    {
        return str_contains($body, 'PagedList::PAGE_RULES')
            || str_contains($body, 'PagedList::SIZE_RULES')
            || preg_match('/[\'"](offset|limit)[\'"]\s*=>/', $body) === 1;
    }

    /** @param array<string, string> $paging */
    private function listCouponsWith(array $paging): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer ' . self::VENDOR_TOKEN)
            ->getJson(self::COUPON_LIST . ($paging === [] ? '' : '?' . http_build_query($paging)));
    }
}
