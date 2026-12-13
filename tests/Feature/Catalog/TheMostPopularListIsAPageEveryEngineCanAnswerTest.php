<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Enums\PagedList;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RefusesASilentColumnRead;
use Tests\TestCase;

/**
 * One list, three defects, all three in `getTopRatedList()` and the two routes that read it.
 *
 * ## The clause no strict engine parses
 *
 * `ProductRepository::getTopRatedList()` filtered with `having('reviews_count', '>', 0)` and never grouped. `reviews_count`
 * is the alias of a `withCount` subquery, not an aggregate of that query, and what the engines say about it was measured on
 * a MariaDB server in the container rather than inferred:
 *
 * | engine | `select * from t having n > 0` |
 * | --- | --- |
 * | MariaDB, `sql_mode=STRICT_TRANS_TABLES` | answers, filtered correctly |
 * | MariaDB, `sql_mode=ONLY_FULL_GROUP_BY` -- MySQL 8's own default | `ERROR 1463 Non-grouping field 'n' is used in HAVING clause` |
 * | SQLite | `General error: 1 HAVING clause on a non-aggregate query` |
 *
 * So the seller app's most-popular list, the admin dashboard's two most-rated lists and the vendor dashboard's were a 500 on
 * a default production server, and the lenient server this application ships `'strict' => false` for was the only place they
 * worked. `top_delivery_man` in the same controller carries the same note about the same family, one `COUNT()` on.
 *
 * ## The page size that divides by itself
 *
 * `most_popular_products` asked for `(int)($request['limit'] ?? getWebConfig(name: 'pagination_limit'))`. A shop that has
 * never written that setting is answered null, `(int) null` is 0, and `getTopRatedList()` hands 0 to a
 * `LengthAwarePaginator`, which divides the total by it. Two siblings -- `getRestockRequestList` and
 * `ClearanceSaleController::list` -- handed the same null straight to `int|string $dataLimit`, which is not nullable: a
 * TypeError.
 *
 * ## The page that is the last one
 *
 * `offset: (int)$request['offset'] ?? 1` casts before it tests: `(int) null` is 0 and `0 ?? 1` is 0, because `??` tests for
 * null and 0 is not null. `getTopRatedList()` then reads `slice(($page - 1) * $perPage, $perPage)`, so a caller that asked
 * for no page at all was answered the LAST page of the list. Same family as the four chat routes of round 19.
 *
 * All five sites now ask `App\Enums\PagedList`, which already owned what a caller MAY ask for and now owns what the figures
 * ARE when the caller names none.
 */
class TheMostPopularListIsAPageEveryEngineCanAnswerTest extends TestCase
{
    use BuildsProductCatalog;
    use RefusesASilentColumnRead;

    private const SELLER = 4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->refuseASilentColumnRead();
        $this->buildCatalogTables();
        $this->seedCatalog();
    }

    private function productWithReviews(int $id, int $reviews, int $courierReviews = 0): void
    {
        $this->insertProduct(id: $id, name: 'Product ' . $id, userId: self::SELLER, addedBy: 'seller');
        for ($review = 0; $review < $reviews; $review++) {
            DB::table('reviews')->insert(['product_id' => $id, 'delivery_man_id' => null, 'rating' => 5, 'status' => 1]);
        }
        for ($review = 0; $review < $courierReviews; $review++) {
            DB::table('reviews')->insert(['product_id' => $id, 'delivery_man_id' => 7, 'rating' => 5, 'status' => 1]);
        }
    }

    private function theMostPopular(int|string $dataLimit = 'all', ?int $offset = null): array
    {
        return app(ProductRepositoryInterface::class)->getTopRatedList(
            filters: ['user_id' => self::SELLER, 'added_by' => 'seller', 'request_status' => 1],
            dataLimit: $dataLimit,
            offset: $offset,
        )->pluck('id')->all();
    }

    public function test_the_list_answers_on_this_engine_and_holds_only_reviewed_products(): void
    {
        $this->productWithReviews(id: 71, reviews: 2);
        $this->productWithReviews(id: 72, reviews: 0);

        $this->assertSame([71], $this->theMostPopular());
    }

    public function test_a_couriers_review_does_not_make_a_product_popular(): void
    {
        $this->productWithReviews(id: 73, reviews: 0, courierReviews: 3);

        $this->assertSame([], $this->theMostPopular());
    }

    public function test_the_most_reviewed_product_comes_first(): void
    {
        $this->productWithReviews(id: 74, reviews: 1);
        $this->productWithReviews(id: 75, reviews: 4);

        $this->assertSame([75, 74], $this->theMostPopular());
    }

    public function test_the_page_asked_for_is_the_page_answered(): void
    {
        $this->productWithReviews(id: 76, reviews: 3);
        $this->productWithReviews(id: 77, reviews: 2);
        $this->productWithReviews(id: 78, reviews: 1);

        $this->assertSame([76], $this->theMostPopular(dataLimit: 1, offset: 1));
        $this->assertSame([77], $this->theMostPopular(dataLimit: 1, offset: 2));
        $this->assertSame([78], $this->theMostPopular(dataLimit: 1, offset: 3));
    }

    /** The shape the three routes used to pass, kept as a reminder of what the owner exists to stop them passing. */
    public function test_a_page_of_no_rows_is_not_a_page(): void
    {
        $this->productWithReviews(id: 79, reviews: 1);

        $this->expectException(\DivisionByZeroError::class);
        $this->theMostPopular(dataLimit: 0, offset: 1);
    }

    public function test_the_page_size_falls_back_to_the_repositories_own_default(): void
    {
        $this->setBusinessSetting(type: 'pagination_limit', value: '');

        $this->assertSame(DEFAULT_DATA_LIMIT, PagedList::sizeOrTheShopsDefault(null));
        $this->assertSame(DEFAULT_DATA_LIMIT, PagedList::sizeOrTheShopsDefault('0'));
        $this->assertSame(DEFAULT_DATA_LIMIT, PagedList::sizeOrTheShopsDefault('-5'));
        $this->assertSame(DEFAULT_DATA_LIMIT, PagedList::sizeOrTheShopsDefault('a word'));
        $this->assertSame(7, PagedList::sizeOrTheShopsDefault('7'));
        $this->assertSame(7, PagedList::sizeOrTheShopsDefault(7));
    }

    public function test_a_configured_page_size_is_the_page_size(): void
    {
        $this->setBusinessSetting(type: 'pagination_limit', value: '12');

        $this->assertSame(12, PagedList::sizeOrTheShopsDefault(null));
        $this->assertSame(3, PagedList::sizeOrTheShopsDefault('3'));
    }

    public function test_a_caller_that_names_no_page_is_answered_the_first_one(): void
    {
        $this->assertSame(1, PagedList::pageCountedFromOne(null));
        $this->assertSame(1, PagedList::pageCountedFromOne('0'));
        $this->assertSame(1, PagedList::pageCountedFromOne('-3'));
        $this->assertSame(1, PagedList::pageCountedFromOne('a word'));
        $this->assertSame(3, PagedList::pageCountedFromOne('3'));
        $this->assertSame(3, PagedList::pageCountedFromOne(3));
    }

    /**
     * The census, so the next list route cannot reopen it: outside the owner itself, no site in the application reads a page
     * size as `?? getWebConfig(...)`, which is the expression that was null on an unconfigured shop at all five sites.
     */
    public function test_no_site_but_the_owner_reads_a_page_size_from_the_setting_itself(): void
    {
        $sites = [];
        foreach ($this->everyPhpFileOfTheApplication() as $path) {
            if (str_ends_with($path, 'app/Enums/PagedList.php')) {
                continue;
            }
            $source = (string) file_get_contents($path);
            foreach (explode("\n", $source) as $number => $line) {
                if (preg_match("/\?\?\s*getWebConfig\(name: (WebConfigKey::PAGINATION_LIMIT|'pagination_limit')\)/", $line) === 1) {
                    $sites[] = substr($path, strlen(base_path()) + 1) . ':' . ($number + 1);
                }
            }
        }

        $this->assertSame([], $sites, "A page size read from the setting with no floor is null on a shop that never wrote it:\n" . implode("\n", $sites));
    }

    /**
     * The clause census. Every `having` in the application is in a chain that groups as well; the one that was not is the
     * defect this file was written for, and it is the whole of the rule.
     *
     * The chain is cut out by walking out from the call in both directions, through nested parentheses and braces, to the
     * `;` or `{` that bounds it -- not by splitting the file on `;`, which was the first draft and gave a FALSE PASS on the
     * unfixed tree: a closure inside the same chain (`->when($whereIn, function ($query) { return ...; })`) carries a `;` of
     * its own, so the fragment holding `->having(` ran on into the next statement and found a `groupBy` that belonged to
     * another query. An instrument that passes on the defect it was written for is worse than none, so it is cut properly.
     */
    public function test_every_having_in_the_application_groups_as_well(): void
    {
        $ungrouped = [];
        foreach ($this->everyPhpFileOfTheApplication() as $path) {
            $source = $this->withoutStringLiteralsOrComments((string) file_get_contents($path));
            foreach ($this->positionsOfHaving($source) as $position) {
                $chain = $this->chainAround(source: $source, position: $position);
                if (!str_contains($chain, '->groupBy(')) {
                    $ungrouped[] = substr($path, strlen(base_path()) + 1) . ': ' . trim((string) preg_replace('/\s+/', ' ', $chain));
                }
            }
        }

        $this->assertSame([], $ungrouped, "A HAVING with no GROUP BY is ERROR 1463 under ONLY_FULL_GROUP_BY and a QueryException on SQLite:\n" . implode("\n", $ungrouped));
    }

    public function test_the_most_popular_route_asks_what_a_caller_may_send(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/RestAPI/v3/seller/ProductController.php'));
        $method = substr($source, (int) strpos($source, 'public function most_popular_products'));
        $method = substr($method, 0, (int) strpos($method, 'public function top_delivery_man'));

        $this->assertStringContainsString('PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL', $method);
        $this->assertStringContainsString('PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL', $method);
        $this->assertStringContainsString('PagedList::sizeOrTheShopsDefault($request[\'limit\'])', $method);
        $this->assertStringContainsString('PagedList::pageCountedFromOne($request[\'offset\'])', $method);
    }

    /** @return list<string> */
    private function everyPhpFileOfTheApplication(): array
    {
        $files = [];
        foreach (['app', 'Modules'] as $directory) {
            $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($directory)));
            foreach ($walk as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);

        return $files;
    }

    /**
     * Every string literal and every comment blanked, keeping each byte's position, so a brace, a bracket or a semicolon
     * inside one cannot move where a chain begins or ends.
     *
     * Done with the tokeniser and not a regex over quotes, which was the first draft and was WORSE than the crude statement
     * split it replaced: an apostrophe in an ordinary comment -- "MySQL 8's own default", "the caller's" -- opens a string as
     * far as a regex can tell, so the blanking swallowed the code after it and the census found nothing to report at all.
     * Measured: on the unfixed tree it reported `hits: 0` for the file holding the defect.
     */
    private function withoutStringLiteralsOrComments(string $source): string
    {
        $blanked = '';
        foreach (token_get_all($source) as $token) {
            if (is_string($token)) {
                $blanked .= $token;
                continue;
            }
            $blanked .= in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML], true)
                ? str_repeat(' ', strlen($token[1]))
                : $token[1];
        }

        return $blanked;
    }

    /** @return list<int> */
    private function positionsOfHaving(string $source): array
    {
        preg_match_all('/->having(Raw)?\(/', $source, $matches, PREG_OFFSET_CAPTURE);

        return array_map(static fn (array $match): int => (int) $match[1], $matches[0]);
    }

    /**
     * The one chained statement a call belongs to: out from the call in both directions, counting nested `(` and `{` so a
     * closure's own `;` and brackets are stepped over, as far as the `;`, `{` or `}` that bounds the statement itself.
     */
    private function chainAround(string $source, int $position): string
    {
        $start = 0;
        $depth = 0;
        for ($index = $position; $index >= 0; $index--) {
            $character = $source[$index];
            if ($character === '}' || $character === ')') {
                $depth++;
            } elseif ($character === '{' || $character === '(') {
                if ($depth === 0) {
                    $start = $index + 1;
                    break;
                }
                $depth--;
            } elseif ($character === ';' && $depth === 0) {
                $start = $index + 1;
                break;
            }
        }

        $end = strlen($source);
        $depth = 0;
        for ($index = $position; $index < strlen($source); $index++) {
            $character = $source[$index];
            if ($character === '{' || $character === '(') {
                $depth++;
            } elseif ($character === '}' || $character === ')') {
                if ($depth === 0) {
                    $end = $index;
                    break;
                }
                $depth--;
            } elseif ($character === ';' && $depth === 0) {
                $end = $index;
                break;
            }
        }

        return substr($source, $start, $end - $start);
    }
}
