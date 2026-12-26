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
 * A page asked for in numbers on the sixteen routes that never asked for one at all.
 *
 * `APageOfAListIsAskedForInNumbersTest` covers the rule sets that said `'limit' => 'required'` and nothing else: the field had to BE
 * there, and what it held was the paginator's problem. These sixteen methods are the other case. They have no rule set anywhere -- no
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
 * The nine above could ask `required` because `required` was already what they asked. These sixteen never did, and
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
 * The other fourteen are the same two fields through the same two constants, and they are covered the way their own routes can be covered
 * without fourteen guards' worth of fixture: the constants are asked of a real `Validator`, and every one of the sixteen call sites is
 * read to confirm it names the constant rather than a rule of its own. That is the split `APageOfAListIsAskedForInNumbersTest` and
 * `ADeliveryFigureIsNeverBelowZeroTest` both make, and for the same reason.
 */
class AnOptionalPageIsStillAskedForInNumbersTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    /**
     * The sixteen call sites, as `file => how many of them that file holds`.
     *
     * The fifteenth is `RestAPI/v3/seller/ProductController::most_popular_products`, which this census did not cover when it was
     * written because the route asked for neither figure in numbers. It was found later to be a 500 on both of them -- a page size
     * of 0 divides a `LengthAwarePaginator`'s total by zero, and a page of 0 slices the LAST page -- and so it now asks through the
     * same two constants as the others, and `top_selling_products` beside it was the same division by zero for a call that names no size.
     */
    private const CALL_SITES = [
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php' => 2,
        'app/Http/Controllers/RestAPI/v3/seller/CouponController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/DeliveryManCashCollectController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/DeliveryManController.php' => 4,
        'app/Http/Controllers/RestAPI/v3/seller/DeliverymanWithdrawController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => 4,
        'app/Http/Controllers/Web/WebController.php' => 2,
    ];

    /**
     * The sites whose `offset` is a ZERO-based page index, and how many times each writes the rule.
     *
     * These page by `$request['offset'] + 1`, so 0 is the first page and the floor is 0. Every other site in CALL_SITES hands `offset`
     * straight to `'page'`, so 0 is page zero and the floor is 1. {@see \App\Enums\PagedList::PAGE_RULES_WHERE_THE_FIRST_PAGE_IS_ZERO}
     */
    private const ZERO_BASED_PAGE_SITES = [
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

        // The whole reason these sixteen ask `nullable` and not `required`: this call has worked since the first commit.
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
    public function test_the_rule_set_the_other_fourteen_ask_refuses_a_word_and_a_figure_below_one(array $rules, string $field): void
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
            'absent is not a refusal on these sixteen: ' . $field,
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

    public function test_every_one_of_the_sixteen_call_sites_asks_through_the_one_constant(): void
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
            $zeroBased = self::ZERO_BASED_PAGE_SITES[$file] ?? 0;

            $this->assertSame(
                $expected - $zeroBased,
                substr_count($source, "'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,"),
                $file . ' does not ask the page through the one constant as many times as it pages without requiring one',
            );
            $this->assertSame(
                $zeroBased,
                substr_count($source, "'offset' => PagedList::PAGE_RULES_WHERE_THE_FIRST_PAGE_IS_ZERO,"),
                $file . ' pages from zero in ' . $zeroBased . ' place(s) and does not say so in its rule',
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

    /**
     * The floor a site asks for matches the arithmetic it pages with, everywhere.
     *
     * One field name, `offset`, carries two conventions in this application. A site that writes `'page', $request['offset']` is
     * one-based, so 0 is page zero and must be refused. A site that writes `'page', $request['offset'] + 1` is zero-based, so 0 is the
     * FIRST page and must be answered. The rule line looks identical in both cases and the difference is a `+ 1` somewhere further down
     * the method, which is why reading the rule tells you nothing and this census exists.
     *
     * It was not hypothetical. Both web review routes page from zero and were given `min:1` when these rules were written, so
     * `/review-list-product` answered `{"message":"The offset must be at least 1."}` to page one and the review list on every product
     * page was a 422. `HiddenProductExposureTest` went red in six places and said exactly that; nothing paired the two facts.
     *
     * Asserted in both directions, because either mismatch is a defect: a method that adds one must ask the zero-based floor, and a
     * method that asks the zero-based floor must add one -- otherwise it has quietly allowed page zero, which reaches the paginator as
     * `'page', 0` and leaves the bare `OFFSET` no engine parses.
     */
    public function test_every_site_asks_the_floor_that_matches_the_page_arithmetic_it_uses(): void
    {
        $root = dirname(__DIR__, 3);
        $checked = 0;

        foreach ($this->methodsThatPageOnAPostedOffset($root) as $where => $method) {
            $checked++;

            $addsOne = preg_match("/offset'\]\s*\+\s*1/", $method) === 1;
            $asksZeroBased = str_contains($method, 'PAGE_RULES_WHERE_THE_FIRST_PAGE_IS_ZERO');
            $asksOneBased = str_contains($method, 'PAGE_RULES_WHERE_PAGING_IS_OPTIONAL')
                || preg_match('/PagedList::PAGE_RULES\b/', $method) === 1;

            if ($addsOne) {
                $this->assertTrue(
                    $asksZeroBased,
                    $where . ' pages by $request[\'offset\'] + 1, so offset=0 is its FIRST page, and it does not ask the zero-based '
                        . 'floor; a one-based floor refuses page one',
                );
                $this->assertFalse(
                    $asksOneBased,
                    $where . ' pages from zero and also asks a one-based floor, which refuses its own first page',
                );

                continue;
            }

            $this->assertFalse(
                $asksZeroBased,
                $where . ' asks the zero-based floor without adding one to the offset, so it now allows page zero -- which reaches the '
                    . 'paginator as \'page\', 0 and leaves the bare OFFSET no engine parses',
            );
        }

        $this->assertGreaterThan(
            0,
            $checked,
            'this census read no method that pages on a posted offset, so it is asserting nothing',
        );
    }

    /**
     * Every method in `app/` and `Modules/` that hands a posted `offset` to a paginator, keyed by `file::method`.
     *
     * Split on `function` boundaries rather than parsed: the question asked of each body is whether two literal shapes are present in
     * it, and a method is the smallest unit in which both the rule line and the arithmetic appear.
     *
     * @return array<string, string>
     */
    private function methodsThatPageOnAPostedOffset(string $root): array
    {
        $files = [];
        exec(
            sprintf('cd %s && grep -rl --include=*.php %s app Modules 2>/dev/null', escapeshellarg($root), escapeshellarg("offset']")),
            $files,
        );

        $methods = [];

        foreach ($files as $file) {
            // The rules file itself quotes both conventions in its docblock, including the arithmetic each one goes with. It is the
            // thing being documented, not a site that pages, so reading it as one makes this census fail on its own explanation.
            if ($file === 'app/Enums/PagedList.php') {
                continue;
            }

            $source = (string) file_get_contents($root . '/' . $file);
            $pieces = preg_split('/(?=\n    (?:public|protected|private|static)?\s*function\s)/', $source) ?: [];

            foreach ($pieces as $piece) {
                if (preg_match("/'page',\s*\(?\s*\\\$request\['offset'\]/", $piece) !== 1) {
                    continue;
                }

                $name = preg_match('/function\s+(\w+)/', $piece, $m) === 1 ? $m[1] : 'unknown';
                $methods[$file . '::' . $name] = $piece;
            }
        }

        return $methods;
    }
}
