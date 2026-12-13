<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\RestockProductRepositoryInterface;
use App\Contracts\Repositories\StockClearanceProductRepositoryInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/**
 * The page a list is asked for is the page it answers, on the routes whose callers send it as `offset`.
 *
 * Laravel's paginator takes its page from the request parameter named `page` and from nowhere else. Both Flutter
 * applications send the page as `offset` -- 35 call sites in the customer app and 25 in the seller app -- and so do the
 * API routes' own responses, which echo back an `offset` field. The repositories were written for that: every list method
 * in them declares `?int $offset = null`.
 *
 * **240 of them never read it.** Three do. The rest ended in `$query->paginate($dataLimit)`, which ignores the argument
 * and asks the resolver, so a caller that sent `offset=2` was answered page 1. Measured before the fix, on three
 * clearance rows at one row a page:
 *
 * | asked | answered |
 * |---|---|
 * | `offset: 1` | `[1]` |
 * | `offset: 2` | `[1]`, and `currentPage()` said 1 |
 * | `page=2` in the request | `[2]` |
 *
 * So the seller app's clearance-sale list, its payout-method lists and both apps' restock lists appended their first page
 * to itself on every scroll, for as long as the user kept scrolling. The fix is the shape 61 other sites in this
 * application already use -- `paginate($dataLimit, ['*'], 'page', request()->get('page', $offset))` -- which keeps `page`
 * winning where a caller sends it, because that is what the panel's own "load more" endpoints send.
 *
 * This covers the four repositories those routes use. The other 236 methods are not touched here: a route that is only
 * ever called with `page` is already right, and the measurement that says which those are is a census, not a guess.
 * {@see test_no_paginating_method_of_the_four_repositories_drops_the_page_it_declares} is what stops a new method in
 * these four from dropping it again.
 */
class ThePageAnAppAsksForIsThePageItIsAnsweredTest extends TestCase
{
    use BuildsProductCatalog;

    private const SELLER = 4;

    /** The repositories whose list methods are reached by a route whose caller sends the page as `offset`. */
    private const REPOSITORIES_REACHED_BY_AN_OFFSET_SENDING_CALLER = [
        'app/Repositories/StockClearanceProductRepository.php',
        'app/Repositories/RestockProductRepository.php',
        'app/Repositories/VendorWithdrawMethodInfoRepository.php',
        'app/Repositories/WithdrawalMethodRepository.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();

        for ($row = 1; $row <= 3; $row++) {
            $this->insertProduct(id: 70 + $row, name: 'clearance ' . $row, addedBy: 'seller', userId: self::SELLER);

            DB::table('stock_clearance_products')->insert([
                'id' => $row,
                'product_id' => 70 + $row,
                'user_id' => self::SELLER,
                'added_by' => 'vendor',
                'is_active' => true,
                'discount_type' => 'percentage',
                'discount_amount' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('restock_products')->insert([
                'id' => $row,
                'product_id' => 70 + $row,
                'variant' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return list<int> */
    private function clearancePage(?int $offset, int $size = 1): array
    {
        $list = app(StockClearanceProductRepositoryInterface::class)->getListWhere(
            filters: ['added_by' => 'vendor', 'user_id' => self::SELLER],
            dataLimit: $size,
            offset: $offset,
        );

        return collect($list->items())->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function test_the_second_page_of_a_clearance_list_is_the_second_row_and_not_the_first_again(): void
    {
        $this->assertSame([1], $this->clearancePage(offset: 1));
        $this->assertSame([2], $this->clearancePage(offset: 2), 'offset=2 answered page 1 before this fix');
        $this->assertSame([3], $this->clearancePage(offset: 3));
    }

    public function test_the_page_the_answer_reports_is_the_page_the_rows_came_from(): void
    {
        $list = app(StockClearanceProductRepositoryInterface::class)->getListWhere(
            filters: ['added_by' => 'vendor', 'user_id' => self::SELLER],
            dataLimit: 1,
            offset: 2,
        );

        $this->assertSame(2, $list->currentPage());
        $this->assertSame(3, $list->total());
    }

    public function test_a_caller_that_names_no_page_is_answered_the_first_one(): void
    {
        $this->assertSame([1], $this->clearancePage(offset: null));
    }

    /** What the panel's own "load more" endpoints send, and what they must keep getting. */
    public function test_an_explicit_page_parameter_still_wins_over_the_offset(): void
    {
        request()->merge(['page' => 3]);

        $this->assertSame([3], $this->clearancePage(offset: 1), 'a request that names page 3 is answered page 3');
    }

    public function test_a_list_asked_for_whole_is_not_a_page_at_all(): void
    {
        $whole = app(StockClearanceProductRepositoryInterface::class)->getListWhere(
            filters: ['added_by' => 'vendor', 'user_id' => self::SELLER],
            dataLimit: 'all',
            offset: 2,
        );

        $this->assertInstanceOf(EloquentCollection::class, $whole);
        $this->assertSame([1, 2, 3], $whole->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    public function test_the_restock_lists_answer_the_page_they_are_asked_for(): void
    {
        $repository = app(RestockProductRepositoryInterface::class);

        $byWhere = $repository->getListWhere(dataLimit: 1, offset: 2);
        $byBetween = $repository->getListWhereBetween(dataLimit: 1, offset: 2);

        $this->assertSame([2], collect($byWhere->items())->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame([2], collect($byBetween->items())->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    /**
     * The census that keeps the four honest. A method that declares a page and then calls `paginate($dataLimit)` alone
     * has dropped it, whatever its docblock says, so the shape is what is checked.
     */
    public function test_no_paginating_method_of_the_four_repositories_drops_the_page_it_declares(): void
    {
        $dropped = [];

        foreach (self::REPOSITORIES_REACHED_BY_AN_OFFSET_SENDING_CALLER as $file) {
            $source = (string) file_get_contents(base_path($file));

            foreach ($this->methodsOf($source) as $name => $body) {
                if (!str_contains($body, '->paginate(')) {
                    continue;
                }
                if (!str_contains($body, '$offset')) {
                    $dropped[] = $file . '::' . $name . ' paginates without reading the page it declares';
                }
            }
        }

        $this->assertSame([], $dropped, implode("\n", $dropped));
    }

    public function test_the_clearance_route_passes_the_page_its_app_sends(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/RestAPI/v3/seller/ClearanceSaleController.php'));

        $this->assertStringContainsString("offset: PagedList::pageCountedFromOne(\$request['offset']),", $source);
    }

    /** @return array<string, string> method name => its body, for the methods that declare a page */
    private function methodsOf(string $source): array
    {
        $methods = [];

        preg_match_all('/public function (\w+)\(([^)]*)\)/', $source, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($found as $match) {
            if (!str_contains($match[2][0], '$offset')) {
                continue;
            }

            $open = strpos($source, '{', $match[0][1] + strlen($match[0][0]));
            if ($open === false) {
                continue;
            }

            $depth = 0;
            for ($at = $open; $at < strlen($source); $at++) {
                $depth += $source[$at] === '{' ? 1 : ($source[$at] === '}' ? -1 : 0);
                if ($depth === 0) {
                    break;
                }
            }

            $methods[$match[1][0]] = substr($source, $open, $at - $open);
        }

        return $methods;
    }
}
