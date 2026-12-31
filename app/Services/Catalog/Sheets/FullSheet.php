<?php

namespace App\Services\Catalog\Sheets;

use App\Models\Product;
use App\Services\Catalogue\ProductFacts;
use Illuminate\Support\Collection;
use Modules\TaxModule\app\Models\Taxable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The sheet products leave in and come back in: a line for each product under its code, and one for each of its kinds beneath it.
 *
 * It holds the columns of the sheet new products were always brought in with, so that one is read as well, and those a product that is there already needs:
 * its code and barcode, the kind a line is about, its words in every language of the shop, all its pictures, what it tells of itself in the fields the shop asks
 * for, and the count that stood when the sheet was written.
 */
final class FullSheet
{
    /** Two of a sheet that is taken as this one and not as the old one. */
    public const CODE = 'code';
    public const BARCODE = 'barcode';

    public const VARIANT = 'variant';

    /** The count when the sheet was written: what was sold until it comes back stays sold. */
    public const STOCK_WAS = 'stock_was';

    /** Why a line was refused, in the sheet of the refused ones. It is not read when that sheet comes back. */
    public const WHY = 'why';

    private const NAMES = ['name' => 'name', 'details' => 'description'];

    public function __construct(private readonly PicturesOfASheet $pictures, private readonly ProductFacts $facts)
    {
    }

    /** @return list<string> the languages besides the one the product itself is written in */
    public static function languages(): array
    {
        $languages = getWebConfig(name: 'pnc_language');

        return array_values(array_filter(is_array($languages) ? $languages : [], static fn (mixed $language): bool => is_string($language) && $language !== 'en'));
    }

    /** @return list<string> */
    public static function columns(): array
    {
        $inEach = static fn (string $column): array => [$column, ...array_map(static fn (string $language): string => $column . '_' . $language, self::languages())];

        return [
            self::CODE, self::BARCODE, self::VARIANT, 'variant_code', ...$inEach('name'), 'unit_price', 'discount', 'discount_type', 'current_stock', self::STOCK_WAS, 'status',
            'category_id', 'sub_category_id', 'sub_sub_category_id', 'brand_id', 'unit', 'minimum_order_qty', 'refundable', 'tax_ids', 'youtube_video_url', 'thumbnail', 'images', ...$inEach('details'),
            ...array_keys(app(ProductFacts::class)->columns()),
        ];
    }

    /** @return array{key: string, locale: string}|null the translation a column writes, or null for one that is not a word in another language */
    public static function translationOf(string $column): ?array
    {
        foreach (self::NAMES as $name => $key) {
            foreach (self::languages() as $language) {
                if ($column === $name . '_' . $language) {
                    return ['key' => $key, 'locale' => $language];
                }
            }
        }

        return null;
    }

    /**
     * @param list<int> $taxIds
     * @return list<array<string, string|int|float|null>> the product as its lines say it: the product first, then its kinds
     */
    public function linesOf(Product $product, array $taxIds): array
    {
        $kinds = self::kindsOf(product: $product);
        $isCounted = $product->product_type !== 'digital';
        $price = static fn (float|int|string|null $stored): float => withinTheMarketOfProduct(product: $product, callback: static fn (): float => round((float) usdToDefaultCurrency(amount: (float) $stored), productPriceDecimals($product)));
        $stock = $isCounted && $kinds === [] ? (int) $product->current_stock : null;

        $words = [];
        foreach (self::columns() as $column) {
            $translation = self::translationOf(column: $column);
            if ($translation !== null) {
                $words[$column] = $product->translations->first(static fn (object $row): bool => $row->locale === $translation['locale'] && $row->key === $translation['key'])?->value;
            }
        }

        $lines = [[
            self::CODE => $product->code,
            self::BARCODE => $product->barcode,
            'name' => $product->getRawOriginal('name'),
            'details' => $product->getRawOriginal('details'),
            'unit_price' => $price($product->unit_price),
            'discount' => self::isShare(type: $product->discount_type) ? (float) $product->discount : $price($product->discount),
            'discount_type' => self::isShare(type: $product->discount_type) ? 'percent' : 'flat',
            'current_stock' => $stock,
            self::STOCK_WAS => $stock,
            'status' => (int) $product->status,
            'category_id' => self::id($product->category_id),
            'sub_category_id' => self::id($product->sub_category_id),
            'sub_sub_category_id' => self::id($product->sub_sub_category_id),
            'brand_id' => self::id($product->brand_id),
            'unit' => $product->unit,
            'minimum_order_qty' => (int) $product->minimum_order_qty,
            'refundable' => (int) $product->refundable,
            'tax_ids' => implode(',', $taxIds),
            'youtube_video_url' => $product->video_url,
            'thumbnail' => $product->getRawOriginal('thumbnail'),
            'images' => implode(',', $this->pictures->namesOf(product: $product)),
        ] + $words + $this->facts->asInASheet(product: $product)];
        foreach ($kinds as $kind) {
            $count = $isCounted ? (int) ($kind['qty'] ?? 0) : null;
            $lines[] = [
                self::CODE => $product->code, self::VARIANT => $kind['type'], 'variant_code' => $kind['sku'] ?? null,
                'unit_price' => $price($kind['price'] ?? 0), 'current_stock' => $count, self::STOCK_WAS => $count,
            ];
        }

        return $lines;
    }

    /** @return list<array<string, mixed>> */
    public static function kindsOf(Product $product): array
    {
        $kinds = json_decode((string) $product->getRawOriginal('variation'), true);

        return array_values(array_filter(is_array($kinds) ? $kinds : [], static fn (mixed $kind): bool => is_array($kind) && isset($kind['type'])));
    }

    /** @param list<int> $ids */
    public function writeProducts(string $path, array $ids): void
    {
        $this->write(path: $path, columns: self::columns(), lines: (function () use ($ids): iterable {
            foreach (array_chunk($ids, 200) as $chunk) {
                $products = Product::withoutGlobalScope('translate')->with('translations')->whereIn('id', $chunk)->get()->keyBy('id');
                $taxes = self::taxesOf(productIds: $chunk);
                foreach ($chunk as $id) {
                    if ($products->has($id)) {
                        yield from $this->linesOf(product: $products[$id], taxIds: $taxes[$id] ?? []);
                    }
                }
            }
        })());
    }

    /**
     * @param list<string> $columns
     * @param iterable<array<string, mixed>> $lines
     */
    public function write(string $path, array $columns, iterable $lines): void
    {
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($columns, (new Style())->setFontBold()));
        foreach ($lines as $line) {
            $writer->addRow(new Row(array_map(static fn (string $column): Cell => self::cell(value: $line[$column] ?? null), $columns)));
        }
        $writer->close();
    }

    /**
     * @param list<int> $productIds
     * @return array<int, list<int>>
     */
    public static function taxesOf(array $productIds): array
    {
        return Taxable::where('taxable_type', Product::class)->where('tax_for', 'tax_for_orders')->whereIn('taxable_id', $productIds)->orderBy('tax_id')->get(['taxable_id', 'tax_id'])
            ->groupBy('taxable_id')->map(static fn (Collection $rows): array => $rows->pluck('tax_id')->map(intval(...))->unique()->values()->all())->all();
    }

    public static function isShare(mixed $type): bool
    {
        return in_array($type, ['percent', 'percentage'], true);
    }

    /** A name that begins with an equals sign is a name and no formula. */
    private static function cell(mixed $value): Cell
    {
        return match (true) {
            $value === null, $value === '' => new Cell\EmptyCell(null, null),
            is_int($value), is_float($value) => new Cell\NumericCell($value, null),
            default => new Cell\StringCell((string) $value, null),
        };
    }

    private static function id(mixed $id): ?int
    {
        return (int) $id > 0 ? (int) $id : null;
    }
}
