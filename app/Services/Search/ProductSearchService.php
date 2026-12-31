<?php

namespace App\Services\Search;

use App\Models\Product;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Resolves a customer's search term to ranked product IDs (Phase 2.1). The website and the app ask here and nowhere else, so the same words
 * find the same products in both.
 *
 * Returns IDs rather than models on purpose. The callers already know how to load, filter and paginate products with their own visibility
 * rules, and duplicating any of that here would be a second source of truth for what a customer may see. This decides *which products match
 * and in what order*, nothing else.
 *
 * Ranking, highest first:
 *
 *   1. the whole query equals the name          "سيروم" -> a product actually called سيروم
 *   2. the name starts with the query           "medee" -> every MEDEE product, in one group
 *   3. every word appears in the name
 *   4. every word appears in the name, the brand, the categories, the tags, the codes or the name in another language
 *   5. every word appears there or in the description
 *
 * Only where that finds nothing is a word read as one a letter away (NearWords), and only where that finds nothing either do the products
 * answer that hold some of the words, those that hold most of them first.
 */
class ProductSearchService
{
    /** Ids are small, and a list that is cut says a total that is not true: this only keeps one word from filling the memory of a very large shop. */
    public const MAX_RESULTS = 20000;

    private const NAME = 'name_normalized';

    private const WORDS = 'words_normalized';

    private const TEXT = 'text_normalized';

    private const FULLTEXT = 'psi_words_fulltext';

    /** What InnoDB leaves out of a full-text index of its own accord (INFORMATION_SCHEMA.INNODB_FT_DEFAULT_STOPWORD): asked for there, it is nowhere. */
    private const LEFT_OUT = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or',
        'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    private ?bool $holdsWords = null;

    /** The shortest word the full-text index holds, and 0 where there is no such index: SQLite, or a table from before it. */
    private ?int $shortestIndexed = null;

    public function __construct(
        private readonly ArabicTextNormalizer $normalizer,
        private readonly EqualWords           $equalWords,
        private readonly NearWords            $nearWords,
    )
    {
    }

    /**
     * Everything a search finds, best match first.
     *
     * The index answers. A product that has no row in it yet is found by its stored name and tags, after the others: so a catalogue that was
     * never indexed, or an installation without the table, still answers a search.
     *
     * @return list<int>
     */
    public function found(?string $query): array
    {
        $ids = $this->productIds($query);

        try {
            $ids = [...$ids, ...$this->foundOutsideTheIndex((string) $query)];
        } catch (Throwable) {
            // the index has answered what it knows
        }

        return $ids !== [] ? $ids : $this->nearestTo((string) $query);
    }

    /**
     * Ranked product IDs of the index for a query, each word of which has to be there.
     *
     * @return list<int> best match first; empty when the query has no usable terms
     */
    public function productIds(?string $query, ?string $locale = null, int $limit = self::MAX_RESULTS): array
    {
        $wanted = $this->wanted((string) $query);

        return $this->orNothing(fn (): array => $wanted === [] ? [] : $this->rankedIds(
            normalized: $this->normalizer->normalize($query),
            wanted: $wanted,
            locale: $locale,
            limit: max(1, min($limit, self::MAX_RESULTS)),
        ));
    }

    /** Whether this service can answer at all: lets callers keep their existing path otherwise. */
    public function available(): bool
    {
        return Schema::hasTable('product_search_index');
    }

    /**
     * Terms of a query that match nothing, so the UI can say WHICH word failed rather than "no results": the difference between a dead end
     * and a correction the customer can make.
     *
     * Only products a customer may see count as a match. The index holds every saved product, and a word found only in a draft or disabled
     * one is reported like a word found nowhere, so the hint never tells which words an unreleased product contains.
     *
     * @return list<string>
     */
    public function unmatchedTerms(?string $query, ?string $locale = null): array
    {
        return $this->orNothing(fn (): array => array_values(array_filter(
            $this->normalizer->terms($query),
            fn (string $term): bool => !$this->isSomewhere(same: $this->bothWays($term), locale: $locale),
        )));
    }

    /**
     * What an unsuccessful search may have meant.
     *
     * @return list<int>
     */
    private function nearestTo(string $query): array
    {
        return $this->orNothing(function () use ($query): array {
            $wanted = $this->wanted($query);
            if ($this->holdsWords() && $this->nearWords->areAskedFor()) {
                $nearly = array_map(fn (array $same): array => $this->isSomewhere(same: $same) ? $same : ($this->nearWords->to($same[0]) ?: $same), $wanted);
                $ids = $nearly === $wanted ? [] : $this->rankedIds(normalized: implode(' ', array_column($nearly, 0)), wanted: $nearly);
                if ($ids !== []) {
                    return $ids;
                }
                $wanted = $nearly;
            }

            $telling = array_values(array_filter($wanted, static fn (array $same): bool => mb_strlen($same[0]) >= 3));

            return count($wanted) > 1 && $telling !== [] ? $this->idsWithSomeOf(wanted: $telling) : [];
        });
    }

    /**
     * What each word of the query may be read as: itself, itself without the article, and what the shop says is the same.
     *
     * @return list<non-empty-list<string>>
     */
    private function wanted(string $query): array
    {
        $words = $this->normalizer->terms($query);
        $wanted = [];
        while ($words !== []) {
            $length = 1;
            $same = $this->bothWays($words[0]);
            foreach ($this->equalWords->groups() as $group) {
                foreach ($group as $phrase) {
                    $phrase = explode(' ', $phrase);
                    if (count($phrase) >= $length && array_map($this->normalizer->bare(...), $phrase) === array_map($this->normalizer->bare(...), array_slice($words, 0, count($phrase)))) {
                        $length = count($phrase);
                        $same = [implode(' ', array_slice($words, 0, $length)), ...$group];
                    }
                }
            }
            $wanted[] = array_values(array_unique($same));
            $words = array_slice($words, $length);
        }

        return $wanted;
    }

    /** @return non-empty-list<string> */
    private function bothWays(string $word): array
    {
        return array_values(array_unique([$word, $this->normalizer->bare($word)]));
    }

    /**
     * @param  list<non-empty-list<string>>  $wanted
     * @return list<int>
     */
    private function rankedIds(string $normalized, array $wanted, ?string $locale = null, int $limit = self::MAX_RESULTS): array
    {
        $beside = $this->holdsWords() ? [self::NAME, self::WORDS] : [self::NAME];
        $query = $this->whereEachIsSomewhere(query: $this->baseQuery($locale), wanted: $wanted);

        $inTheName = $this->allOf(columns: [self::NAME], wanted: $wanted);
        $besideTheName = $this->allOf(columns: $beside, wanted: $wanted);
        $escaped = $this->escapeLike($normalized);

        // MAX so a product matching in several locales takes its best score, and each product appears once regardless of how many locale rows
        // it has. The id keeps the order stable between identical runs: without it, pagination can repeat or skip rows.
        return $this->idsOf($query->select('product_id')->selectRaw(
            'MAX(CASE WHEN ' . self::NAME . ' = ? THEN 100 WHEN ' . self::NAME . " LIKE ? THEN 75 WHEN {$inTheName->sql} THEN 50 WHEN {$besideTheName->sql} THEN 30 ELSE 10 END) AS score",
            [$normalized, $escaped . '%', ...$inTheName->bindings, ...$besideTheName->bindings],
        )->limit($limit));
    }

    /**
     * @param  non-empty-list<non-empty-list<string>>  $wanted
     * @return list<int>
     */
    private function idsWithSomeOf(array $wanted): array
    {
        $beside = $this->holdsWords() ? [self::NAME, self::WORDS] : [self::NAME];
        $held = array_map(fn (array $same): object => $this->allOf(columns: $beside, wanted: [$same]), $wanted);

        return $this->idsOf($this->baseQuery(null)
            ->where(function (Builder $either) use ($wanted, $beside): void {
                foreach ($wanted as $same) {
                    $either->orWhere(fn (Builder $where) => $this->whereAnyMatches($where, $beside, $same));
                }
            })
            ->select('product_id')
            ->selectRaw('MAX(' . implode(' + ', array_map(static fn (object $one): string => "CASE WHEN {$one->sql} THEN 1 ELSE 0 END", $held)) . ') AS score', array_merge(...array_column($held, 'bindings')))
            ->limit(self::MAX_RESULTS));
    }

    /** @return list<int> */
    private function idsOf(Builder $scored): array
    {
        return $scored->groupBy('product_id')->orderByDesc('score')->orderBy('product_id')->pluck('product_id')
            ->map(static fn ($id): int => (int) $id)->values()->all();
    }

    /**
     * The products the index has no row for: an import that is still waiting for its turn, a catalogue nobody has indexed yet.
     *
     * @return list<int>
     */
    private function foundOutsideTheIndex(string $query): array
    {
        $words = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($words === []) {
            return [];
        }

        $products = Product::active()->withoutEagerLoads();
        if ($this->available()) {
            $products->whereNotExists(static fn (Builder $row) => $row->selectRaw('1')->from('product_search_index')->whereColumn('product_search_index.product_id', 'products.id'));
        }
        foreach ($words as $word) {
            $like = '%' . $this->escapeLike($word) . '%';
            $products->where(static fn ($either) => $either->where('products.name', 'like', $like)
                ->orWhereHas('translations', static fn ($said) => $said->where('key', 'name')->where('value', 'like', $like))
                ->orWhereHas('tags', static fn ($tags) => $tags->where('tag', 'like', $like)));
        }

        return $products->orderBy('products.id')->limit(self::MAX_RESULTS)->toBase()->pluck('products.id')->map(static fn ($id): int => (int) $id)->all();
    }

    /** @param  non-empty-list<string>  $same */
    private function isSomewhere(array $same, ?string $locale = null): bool
    {
        return $this->whereEachIsSomewhere(query: $this->baseQuery($locale), wanted: [$same])->exists();
    }

    /**
     * Each of the words, in any of the columns. The full-text index answers for the words it holds, in hundredths of the time it takes to read
     * every row; the patterns answer for the rest, and mean the same: a whole word, or the beginning of one.
     *
     * @param  list<non-empty-list<string>>  $wanted
     */
    private function whereEachIsSomewhere(Builder $query, array $wanted): Builder
    {
        $columns = $this->holdsWords() ? [self::NAME, self::WORDS, self::TEXT] : [self::NAME, self::TEXT];
        $indexed = array_filter($wanted, $this->areInTheFullText(...));
        if ($indexed !== []) {
            $asked = implode(' ', array_map(static fn (array $same): string => '+(' . implode(' ', array_map(static fn (string $word): string => $word . '*', $same)) . ')', $indexed));
            $query->whereRaw('MATCH(' . implode(', ', $columns) . ') AGAINST(? IN BOOLEAN MODE)', [$asked]);
        }
        foreach (array_diff_key($wanted, $indexed) as $same) {
            $query->where(fn (Builder $where) => $this->whereAnyMatches($where, $columns, $same));
        }

        return $query;
    }

    /** @param  non-empty-list<string>  $same */
    private function areInTheFullText(array $same): bool
    {
        $shortest = $this->shortestIndexed();
        foreach ($same as $word) {
            if ($shortest === 0 || mb_strlen($word) < $shortest || mb_strlen($word) > 60 || str_contains($word, ' ') || in_array($word, self::LEFT_OUT, true)) {
                return false;
            }
        }

        return true;
    }

    private function shortestIndexed(): int
    {
        if ($this->shortestIndexed === null) {
            $this->shortestIndexed = 0;
            if ($this->holdsWords() && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) && Schema::hasIndex('product_search_index', self::FULLTEXT)) {
                $this->shortestIndexed = max(3, (int) (DB::selectOne('select @@innodb_ft_min_token_size as shortest')->shortest ?? 3));
            }
        }

        return $this->shortestIndexed;
    }

    /** @return object{sql: string, bindings: list<string>} the condition that every word stands in one of the columns, for a CASE */
    private function allOf(array $columns, array $wanted): object
    {
        $condition = DB::query();
        foreach ($wanted as $same) {
            $condition->where(fn (Builder $where) => $this->whereAnyMatches($where, $columns, $same));
        }

        return (object) ['sql' => '(' . substr($condition->getGrammar()->compileWheres($condition), strlen('where ')) . ')', 'bindings' => $condition->getBindings()];
    }

    private function whereAnyMatches(Builder $query, array $columns, array $same): void
    {
        foreach ($columns as $column) {
            foreach ($same as $term) {
                $query->orWhere(fn (Builder $where) => $this->whereTermMatches($where, $column, $term));
            }
        }
    }

    /**
     * Constrain a query so a term matches as a WORD, not as any substring.
     *
     * Substring matching looked fine until it was tested: searching "vitamin c" returned "Vitamin E Cream", because the single letter "c"
     * occurs inside "cream". A customer reads that as a broken search, and the noise grows with catalogue size.
     *
     *   - a term always matches a whole word                                             "c"   -> "vitamin c"
     *   - a term of 3+ characters also matches a word PREFIX, so partial typing works    "vit" -> "vitamin", but "c" !-> "cream"
     *
     * Expressed as plain LIKE patterns covering each position a word can occupy rather than padding the column with CONCAT, which SQLite does
     * not have. Values are already normalised to single-space-separated words, so a space is a reliable boundary.
     */
    private function whereTermMatches(Builder $query, string $column, string $term): void
    {
        $t = $this->escapeLike($term);
        if (mb_strlen($term) >= 3) {
            $query->where($column, 'like', $t . '%')->orWhere($column, 'like', '% ' . $t . '%');

            return;
        }

        $query->where($column, '=', $term)
            ->orWhere($column, 'like', $t . ' %')
            ->orWhere($column, 'like', '% ' . $t)
            ->orWhere($column, 'like', '% ' . $t . ' %');
    }

    private function baseQuery(?string $locale): Builder
    {
        // The storefront narrows the pool BEFORE the cap on how many ids a search resolves: the largest catalogue would otherwise fill all
        // of it and leave a later storefront with a fraction of its matches.
        $query = StorefrontCatalog::restrictProductIds(query: DB::table('product_search_index'), column: 'product_id')
            ->whereIn('product_id', Product::active()->withoutEagerLoads()->select('products.id')->toBase());

        // A locale filter narrows the scan, but only when that locale is actually indexed: otherwise a customer browsing in a language with
        // no translations would get nothing.
        if ($locale !== null && $locale !== '' && DB::table('product_search_index')->where('locale', $locale)->exists()) {
            $query->whereIn('locale', [$locale, ProductSearchIndexer::DEFAULT_LOCALE]);
        }

        return $query;
    }

    /**
     * Escape LIKE wildcards in user input: without this a customer typing "50%" turns the % into "match anything", quietly returning the whole
     * catalogue instead of the products actually named that.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $value);
    }

    private function holdsWords(): bool
    {
        return $this->holdsWords ??= Schema::hasColumn('product_search_index', self::WORDS);
    }

    /** A search must never fail the page it stands on: what cannot be asked has found nothing. */
    private function orNothing(callable $ask): array
    {
        try {
            return $this->available() ? $ask() : [];
        } catch (Throwable) {
            return [];
        }
    }
}
