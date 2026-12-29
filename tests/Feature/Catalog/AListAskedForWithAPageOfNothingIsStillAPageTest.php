<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Enums\PagedList;
use App\Models\Product;
use App\Utils\ProductManager;
use Illuminate\Pagination\LengthAwarePaginator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/**
 * A paginator divides the number of rows by the size of a page. Where that size came straight out of an address (`limit=0`), or was not
 * given at all, the answer was a DivisionByZeroError: a 500 on the search of the website, on the suggestions of the customer app and on
 * the best sellers of the seller app. Whoever builds a paginator by hand now asks {@see PagedList::sizeOrTheShopsDefault()} first.
 */
class AListAskedForWithAPageOfNothingIsStillAPageTest extends TestCase
{
    use BuildsProductCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildCatalogTables();
    }

    /** @return array<string, array{mixed}> */
    public static function sizesThatAreNoPage(): array
    {
        return ['nothing asked' => [null], 'nought' => [0], 'nought out of an address' => ['0'], 'below nought' => [-5], 'a word' => ['banana'], 'empty' => ['']];
    }

    #[DataProvider('sizesThatAreNoPage')]
    public function test_an_empty_and_a_full_list_are_both_answered(mixed $size): void
    {
        $empty = ProductManager::getPriorityWiseClearanceSaleProductsQuery(query: Product::query(), dataLimit: $size, offset: 1);
        $this->assertSame([0, 1], [$empty->total(), $empty->lastPage()]);
        $this->assertGreaterThan(0, $empty->perPage());

        $this->insertProduct(id: 71, name: 'one', addedBy: 'seller', userId: 4);

        $full = ProductManager::getPriorityWiseClearanceSaleProductsQuery(query: Product::query(), dataLimit: $size, offset: 1);
        $this->assertSame([1, 1], [$full->total(), $full->count()]);
    }

    #[DataProvider('sizesThatAreNoPage')]
    public function test_a_collection_is_paged_too(mixed $size): void
    {
        $page = collect([1, 2, 3])->paginate($size);

        $this->assertInstanceOf(LengthAwarePaginator::class, $page);
        $this->assertSame([1, 2, 3], $page->values()->all());
        $this->assertSame(0, collect()->paginate($size)->total());
    }

    public function test_the_best_rated_are_answered_without_a_page_size(): void
    {
        $page = app(ProductRepositoryInterface::class)->getTopRatedList(filters: [], relations: [], dataLimit: 0, offset: 1);

        $this->assertSame([0, 1], [$page->total(), $page->lastPage()]);
    }

    public function test_a_size_that_was_asked_for_stays_as_it_was_asked(): void
    {
        $this->assertSame(2, collect([1, 2, 3])->paginate(2)->perPage());
        $this->assertSame(2, collect([1, 2, 3])->paginate(2)->lastPage());
    }

    /** A new list cannot bring the fault back: the size of every paginator built by hand is written in the code or was asked of the one owner. */
    public function test_every_paginator_built_by_hand_has_a_size_that_is_a_page(): void
    {
        $files = array_filter(explode("\n", (string) shell_exec('cd ' . escapeshellarg(base_path()) . ' && grep -rl "new LengthAwarePaginator(" app Modules --include=*.php')));
        $this->assertGreaterThan(20, count($files));

        $open = [];
        foreach ($files as $file) {
            $lines = file(base_path($file));
            foreach ($lines as $number => $line) {
                if (!str_contains($line, 'new LengthAwarePaginator(') || str_starts_with(ltrim($line), '*')) {
                    continue;
                }
                $begins = max([0, ...array_keys(array_filter(array_slice($lines, 0, $number), static fn (string $above): bool => preg_match('/^\s*(?:public|protected|private) .*function /', $above) === 1))]);
                $around = implode('', array_slice($lines, $begins, $number - $begins + 8));
                if (!preg_match('/PagedList::sizeOrTheShopsDefault\(|\$(?:perPage|singlePageProductCount) = \d+;|self::[A-Z_]+|->pageSize\(/', $around)) {
                    $open[] = $file . ':' . ($number + 1);
                }
            }
        }

        $this->assertSame([], $open);
    }
}
