<?php

namespace App\Services\Search;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSearchIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Builds the normalised search rows of the products (Phase 2.1).
 *
 * One row per locale. The default row carries the product's own name; each translated locale carries that locale's name, so a customer
 * browsing in Arabic is matched against Arabic text rather than against a transliteration of the Latin one. Beside the name stand the
 * words a product is also asked for by: its brand and categories in every language, its tags, its codes, and its names in the other languages.
 *
 * Everything here is derived and idempotent: reindexing a product replaces its rows wholesale, and the whole table can be dropped and
 * rebuilt from source at any time.
 *
 * Written defensively about missing tables and columns. This runs from a product-save path, and a partially migrated installation must not
 * lose the ability to save a product because an index table is not there yet: indexing is an enhancement, never a precondition.
 *
 * What is read is what is STORED. A model answers with the name in the language of the request it is asked in, and with the value before
 * the edit while the edit is being saved, so the rows are read from the tables and never from the model that was handed over.
 */
class ProductSearchIndexer
{
    /** Locale used for the row built from the product's own columns. */
    public const DEFAULT_LOCALE = 'default';

    private const TABLE = 'product_search_index';

    private const READ = ['id', 'name', 'details', 'brand_id', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'code', 'barcode'];

    /** @var array<string, bool> */
    private array $stands = [];

    public function __construct(private readonly ArabicTextNormalizer $normalizer)
    {
    }

    /** Whether indexing can run at all: lets callers skip cleanly on a partially migrated install. */
    public function available(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /** @return int rows written (0 when indexing is unavailable) */
    public function index(Product $product): int
    {
        return $this->indexThese(ids: [(int) $product->id]);
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return int rows written
     */
    public function indexThese(array $ids): int
    {
        try {
            return $this->available() ? $this->write(products: $this->products()->whereIn('id', $ids)->toBase()->get()) : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /** Drop a product's rows: for deletes, where the FK cascade may not run (soft deletes). */
    public function remove(int $productId): void
    {
        try {
            if ($this->available()) {
                ProductSearchIndex::where('product_id', $productId)->delete();
            }
        } catch (Throwable) {
            // nothing to do; the row is derived data
        }
    }

    /**
     * Rebuild the whole index, in chunks because a real catalogue does not fit in memory.
     *
     * @param  callable|null  $progress  called with the running total after each chunk
     * @return int products indexed
     */
    public function rebuild(?callable $progress = null, int $chunkSize = 200): int
    {
        if (!$this->available()) {
            return 0;
        }

        $total = 0;

        $this->products()->toBase()->orderBy('id')->chunkById($chunkSize, function (Collection $products) use (&$total, $progress): void {
            try {
                $this->write(products: $products);
                $total += $products->count();
            } catch (Throwable) {
                // One row nobody can read costs its neighbours nothing.
                foreach ($products as $product) {
                    $total += $this->indexThese(ids: [$product->id]) > 0 ? 1 : 0;
                }
            }
            if ($progress) {
                $progress($total);
            }
        });

        return $total;
    }

    /** @return array<int, int> */
    public function idsWhere(callable $asked, int $limit): array
    {
        return $this->products()->where($asked)->orderBy('id')->limit($limit)->toBase()->pluck('id')->all();
    }

    private function products(): Builder
    {
        return Product::query()->withoutGlobalScopes()->select(array_values(array_intersect(self::READ, Schema::getColumnListing('products'))));
    }

    /** @param  Collection<int, object>  $products */
    private function write(Collection $products): int
    {
        $ids = $products->pluck('id')->all();
        $rows = $this->rowsFor(products: $products);
        $changed = $this->changed(ids: $ids, rows: $rows);

        DB::transaction(static function () use ($ids, $rows, $changed): void {
            // What says the same as before keeps its row, and only the hour it was looked at moves: most saves change a price or a stock.
            ProductSearchIndex::whereIn('product_id', array_diff($ids, $changed))->update(['updated_at' => now()]);
            ProductSearchIndex::whereIn('product_id', $changed)->delete();
            foreach (array_chunk(array_filter($rows, static fn (array $row): bool => in_array($row['product_id'], $changed, true)), 100) as $some) {
                ProductSearchIndex::insert($some);
            }
        });

        return count($rows);
    }

    /** @return list<int> the products whose rows do not say what is written of them */
    private function changed(array $ids, array $rows): array
    {
        $said = static fn (array $row): string => json_encode([$row['locale'], $row['name_normalized'], $row['words_normalized'] ?? null, $row['text_normalized']], JSON_INVALID_UTF8_SUBSTITUTE);
        $written = ProductSearchIndex::whereIn('product_id', $ids)->toBase()->get()
            ->groupBy('product_id')->map(static fn (Collection $of): array => $of->map(static fn (object $row): string => $said((array) $row))->sort()->values()->all());
        $wanted = collect($rows)->groupBy('product_id')->map(static fn (Collection $of): array => $of->map($said)->sort()->values()->all());

        return array_values(array_filter($ids, static fn (int|string $id): bool => ($written[$id] ?? []) !== ($wanted[$id] ?? [])));
    }

    /**
     * @param  Collection<int, object>  $products
     * @return list<array<string, mixed>>
     */
    private function rowsFor(Collection $products): array
    {
        $ids = $products->pluck('id')->all();
        $said = $this->translations(type: Product::class, ids: $ids, keys: ['name', 'description', 'details']);
        $brands = $this->names(table: 'brands', type: Brand::class, ids: $products->pluck('brand_id'));
        $categories = $this->names(table: 'categories', type: Category::class, ids: $products->flatMap(static fn (object $product): array => [
            $product->category_id ?? null, $product->sub_category_id ?? null, $product->sub_sub_category_id ?? null,
        ]));
        $labels = [
            $this->labels(link: 'product_tag', key: 'tag_id', table: 'tags', word: 'tag', ids: $ids),
            $this->labels(link: 'digital_product_authors', key: 'author_id', table: 'authors', word: 'name', ids: $ids),
            $this->labels(link: 'digital_product_publishing_houses', key: 'publishing_house_id', table: 'publishing_houses', word: 'name', ids: $ids),
        ];
        $holdsWords = $this->stands(self::TABLE, 'words_normalized');
        $now = now();

        $rows = [];
        foreach ($products as $product) {
            // Not the slug: it is a frozen copy of an older name, and kept a renamed product findable under the name it no longer has.
            $languages = [self::DEFAULT_LOCALE => ['name' => (string) $product->name, 'details' => (string) ($product->details ?? '')]];
            foreach ($said[$product->id] ?? [] as $locale => $fields) {
                // The panel writes a translated description under `description`; older rows carry the name of the column.
                $languages[$locale] = ['name' => $fields['name'] ?? '', 'details' => $fields['description'] ?? $fields['details'] ?? ''];
            }

            $also = [
                $brands[$product->brand_id ?? 0] ?? '',
                $categories[$product->category_id ?? 0] ?? '', $categories[$product->sub_category_id ?? 0] ?? '', $categories[$product->sub_sub_category_id ?? 0] ?? '',
                ...array_map(static fn (array $label): string => $label[$product->id] ?? '', $labels),
                (string) ($product->code ?? ''), (string) ($product->barcode ?? ''),
            ];

            foreach ($languages as $locale => $fields) {
                if ($locale !== self::DEFAULT_LOCALE && trim($fields['name'] . $fields['details']) === '') {
                    continue;
                }

                $name = $this->normalizer->normalize($fields['name']);
                $rows[] = [
                    'product_id' => $product->id,
                    'locale' => $locale,
                    // The column holds 512 characters, counted as characters so that Arabic is not cut in the middle of one.
                    'name_normalized' => mb_substr($name, 0, 512),
                    'text_normalized' => $this->text(html: $fields['details']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ] + ($holdsWords ? ['words_normalized' => $this->words([$fields['name'], ...array_column($languages, 'name'), ...$also])] : []);
            }
        }

        return $rows;
    }

    /** @param  list<string>  $texts */
    private function words(array $texts): string
    {
        $words = array_unique(explode(' ', $this->normalizer->withBareWords($this->normalizer->normalize(implode(' ', $texts)))));

        return mb_strcut(implode(' ', $words), 0, 60000);
    }

    private function text(string $html): string
    {
        $text = $this->normalizer->normalize(html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5));

        return mb_strcut($this->normalizer->withBareWords($text), 0, 60000);
    }

    /** @return array<int, string> the names of each, in every language, by id */
    private function names(string $table, string $type, Collection $ids): array
    {
        $ids = $ids->filter()->unique()->values()->all();
        if ($ids === [] || !$this->stands($table, 'name')) {
            return [];
        }

        $names = DB::table($table)->whereIn('id', $ids)->pluck('name', 'id')->all();
        foreach ($this->translations(type: $type, ids: $ids, keys: ['name']) as $id => $languages) {
            $names[$id] = implode(' ', [$names[$id] ?? '', ...array_column($languages, 'name')]);
        }

        return $names;
    }

    /** @return array<int, string> the words written on each product through a table between the two, by product */
    private function labels(string $link, string $key, string $table, string $word, array $ids): array
    {
        if (!$this->stands($link, 'product_id') || !$this->stands($table, $word)) {
            return [];
        }

        return DB::table($link)->join($table, "$table.id", '=', "$link.$key")->whereIn("$link.product_id", $ids)
            ->get(["$link.product_id as product", "$table.$word as word"])
            ->groupBy('product')->map(static fn (Collection $rows): string => $rows->implode('word', ' '))->all();
    }

    /** @return array<int, array<string, array<string, string>>> what is said, by id, language and key */
    private function translations(string $type, array $ids, array $keys): array
    {
        if (!$this->stands('translations', 'value')) {
            return [];
        }

        $said = [];
        $rows = DB::table('translations')->where('translationable_type', $type)->whereIn('translationable_id', $ids)->whereIn('key', $keys)
            ->get(['translationable_id', 'locale', 'key', 'value']);
        foreach ($rows as $row) {
            if (!in_array((string) $row->locale, ['', self::DEFAULT_LOCALE], true)) {
                $said[$row->translationable_id][$row->locale][$row->key] = (string) $row->value;
            }
        }

        return $said;
    }

    private function stands(string $table, string $column): bool
    {
        return $this->stands["$table.$column"] ??= Schema::hasColumn($table, $column);
    }
}
