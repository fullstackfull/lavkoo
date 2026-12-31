<?php

namespace App\Services\Marketplace\ProductReview;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * The parts of a product a shop may want to look at before a customer reads them, each one as the rows keep it, so that a part can be read, compared and put back whole.
 */
final class PartsOfAProduct
{
    public const NAME = 'name';
    public const PICTURES = 'pictures';
    public const DESCRIPTION = 'description';
    public const CATEGORY = 'category';
    public const BRAND = 'brand';

    public const ALL = [self::NAME, self::PICTURES, self::DESCRIPTION, self::CATEGORY, self::BRAND];

    private const COLUMNS = [
        self::NAME => ['name', 'slug'],
        self::PICTURES => ['images', 'color_image', 'thumbnail', 'thumbnail_storage_type', 'video_url'],
        self::DESCRIPTION => ['details'],
        self::CATEGORY => ['category_ids', 'category_id', 'sub_category_id', 'sub_sub_category_id'],
        self::BRAND => ['brand_id'],
    ];

    /** The key a text of a part is translated under. */
    private const TEXTS = [self::NAME => 'name', self::DESCRIPTION => 'description'];

    /** @return array<string, array{columns: array<string, mixed>, texts: array<string, string>}> every part as the rows keep it now */
    public function read(int $productId): array
    {
        $row = (array) DB::table('products')->where('id', $productId)->first();
        $texts = DB::table('translations')
            ->where(['translationable_type' => Product::class, 'translationable_id' => $productId])
            ->whereIn('key', array_values(self::TEXTS))->get(['locale', 'key', 'value'])->groupBy('key');

        $parts = [];
        foreach (self::COLUMNS as $part => $columns) {
            $parts[$part] = [
                'columns' => array_intersect_key($row, array_flip($columns)),
                'texts' => isset(self::TEXTS[$part]) ? ($texts[self::TEXTS[$part]] ?? collect())->pluck('value', 'locale')->all() : [],
            ];
        }

        return $parts;
    }

    /**
     * Puts parts into the rows, through the model where what listens to a product (its search, its lists) has to hear of it.
     *
     * @param array<string, array{columns: array<string, mixed>, texts: array<string, string>}> $parts
     */
    public function write(int $productId, array $parts, bool $isHeard): void
    {
        $columns = array_merge([], ...array_column($parts, 'columns'));
        if ($columns !== [] && $isHeard) {
            $product = Product::withoutGlobalScopes()->findOrFail($productId);
            $product->setRawAttributes([...$product->getAttributes(), ...$columns])->save();
        } elseif ($columns !== []) {
            DB::table('products')->where('id', $productId)->update($columns);
        }

        foreach (array_intersect_key($parts, self::TEXTS) as $part => $state) {
            $key = ['translationable_type' => Product::class, 'translationable_id' => $productId, 'key' => self::TEXTS[$part]];
            DB::table('translations')->where($key)->whereNotIn('locale', array_keys($state['texts']))->delete();
            foreach ($state['texts'] as $locale => $value) {
                DB::table('translations')->updateOrInsert($key + ['locale' => $locale], ['value' => $value]);
            }
        }
    }

    /** Whether a customer would meet something else. Another order of the pictures or another way to write the same number is not a change. */
    public function isTheSame(string $part, array $one, array $other): bool
    {
        return match ($part) {
            self::NAME, self::DESCRIPTION => $this->asRead($part, $one) === $this->asRead($part, $other),
            self::PICTURES => [$this->sorted($one), (string) ($one['columns']['video_url'] ?? '')] === [$this->sorted($other), (string) ($other['columns']['video_url'] ?? '')],
            self::CATEGORY => self::categoriesOf($one) === self::categoriesOf($other),
            self::BRAND => (int) ($one['columns']['brand_id'] ?? 0) === (int) ($other['columns']['brand_id'] ?? 0),
        };
    }

    /** @return array<string, string> language => the text a reader of it meets */
    public function asRead(string $part, array $state): array
    {
        $texts = [];
        foreach (array_unique([...(array) getWebConfig(name: 'pnc_language'), 'en', ...array_keys($state['texts'])]) as $language) {
            $texts[$language] = trim((string) ($state['texts'][$language] ?? $state['columns'][$part === self::NAME ? 'name' : 'details'] ?? ''));
        }
        ksort($texts);

        return $texts;
    }

    /** @return array<string, string> path on the disk => name of the picture, the one of the card first */
    public static function picturesOf(array $state): array
    {
        $pictures = [];
        $card = $state['columns']['thumbnail'] ?? null;
        if (is_string($card) && $card !== '') {
            $pictures['product/thumbnail/' . $card] = $card;
        }
        foreach (['images', 'color_image'] as $column) {
            foreach ((array) json_decode((string) ($state['columns'][$column] ?? '[]'), true) as $picture) {
                $name = is_array($picture) ? ($picture['image_name'] ?? null) : $picture;
                if (is_string($name) && $name !== '') {
                    $pictures['product/' . $name] = $name;
                }
            }
        }

        return $pictures;
    }

    /** @return list<int> the category and the ones beneath it */
    public static function categoriesOf(array $state): array
    {
        $listed = array_map(static fn (mixed $entry): int => (int) (is_array($entry) ? $entry['id'] ?? 0 : 0), (array) json_decode((string) ($state['columns']['category_ids'] ?? '[]'), true));

        return array_values(array_filter($listed));
    }

    /**
     * The pictures without the ones that left the product in the meantime, so that nothing is hung that is no longer on the disk.
     *
     * @param array<string, string> $gone path => name
     */
    public static function withoutPictures(array $state, array $gone): array
    {
        foreach (['images', 'color_image'] as $column) {
            $kept = array_filter((array) json_decode((string) ($state['columns'][$column] ?? '[]'), true), static fn (mixed $picture): bool => !isset($gone['product/' . (is_array($picture) ? $picture['image_name'] ?? '' : $picture)]));
            $state['columns'][$column] = json_encode(array_values($kept));
        }

        return $state;
    }

    /** @return list<string> */
    private function sorted(array $state): array
    {
        $paths = array_keys(self::picturesOf($state));
        sort($paths);

        return $paths;
    }
}
