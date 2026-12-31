<?php

namespace App\Services\Search;

use App\Jobs\RebuildProductSearchIndex;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\AfterTheAnswer;
use Illuminate\Database\Eloquent\Builder;

/**
 * The products whose words have changed. A form saves the product first and then its translations, its tags and the rest, so within a request
 * they are indexed once the request has written everything; in a command or a queued job at once.
 */
class ProductsToIndex
{
    /** More than these are the work of the queue. */
    private const AT_ONCE = 2000;

    private const COLUMNS = [
        Product::class => ['id'],
        Brand::class => ['brand_id'],
        Category::class => ['category_id', 'sub_category_id', 'sub_sub_category_id'],
    ];

    /** @var array<class-string, array<int, int>> */
    private array $waiting = [];

    public function __construct(private readonly ProductSearchIndexer $indexer)
    {
    }

    /**
     * @param  string  $type  the product itself, or a brand or a category, whose products carry its name; anything else has no word in a search
     * @param  array<int, int|string>  $ids
     */
    public function add(string $type, array $ids): void
    {
        if (!isset(self::COLUMNS[$type]) || $ids === []) {
            return;
        }

        $isFirst = $this->waiting === [];
        foreach ($ids as $id) {
            $this->waiting[$type][(int) $id] = (int) $id;
        }
        if ($isFirst) {
            AfterTheAnswer::run($this->index(...));
        }
    }

    private function index(): void
    {
        $waiting = $this->waiting;
        $this->waiting = [];
        $products = $this->indexer->idsWhere(limit: self::AT_ONCE + 1, asked: static function (Builder $either) use ($waiting): void {
            foreach ($waiting as $type => $ids) {
                foreach (self::COLUMNS[$type] as $column) {
                    $either->orWhereIn($column, $ids);
                }
            }
        });

        if (count($products) > self::AT_ONCE) {
            RebuildProductSearchIndex::dispatch();

            return;
        }
        foreach (array_chunk($products, 200) as $some) {
            $this->indexer->indexThese(ids: $some);
        }
    }
}
