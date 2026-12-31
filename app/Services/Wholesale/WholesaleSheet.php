<?php

namespace App\Services\Wholesale;

use App\Models\Product;
use App\Models\WholesaleGroup;
use App\Models\WholesalePrice;
use App\Services\Catalog\PriceInItsProductsMoney;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Catalog\Sheets\FullSheet;
use App\Services\Catalog\Sheets\ReadingOfASheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Rap2hpoutre\FastExcel\FastExcel;
use Throwable;

/**
 * The prices of one group as a sheet: a line for each price, found again by the code of the product, by its kind and by the number of pieces it begins at. A line whose
 * price was emptied takes that price away, and a price the sheet says nothing of stays.
 */
final readonly class WholesaleSheet
{
    public const MOST = 5000;

    public const FROM = 'from_quantity';

    public const PRICE = 'wholesale_price';

    private const NAME = 'name';

    private const PUBLIC_PRICE = 'public_price';

    private const COLUMNS = [FullSheet::CODE, FullSheet::VARIANT, self::NAME, self::PUBLIC_PRICE, self::FROM, self::PRICE];

    /** The line of a sheet its first price stands in: the names of the columns stand above it. */
    private const FIRST_LINE = 2;

    private const AT_A_TIME = 500;

    public function __construct(private WholesalePriceList $prices, private FullSheet $sheet, private ProductCodeScope $codes)
    {
    }

    public function write(string $path, WholesaleGroup $group, ?int $sellerId): void
    {
        $this->sheet->write(path: $path, columns: self::COLUMNS, lines: (function () use ($group, $sellerId): iterable {
            foreach ($this->prices->pricesOf(sellerId: $sellerId, group: $group)->with(['product.digitalVariation', 'product.clearanceSale'])->orderBy('product_id')->orderBy('variant')->orderBy(self::FROM)->lazy() as $price) {
                if ($price->product !== null) {
                    yield $this->lineOf(price: $price);
                }
            }
        })());
    }

    /** @return array{written: int, taken: int, refused: list<array{line: int, code: string, why: string}>} */
    public function read(?UploadedFile $file, WholesaleGroup $group, ?int $sellerId): array
    {
        $done = ['written' => 0, 'taken' => 0, 'refused' => []];
        $lines = $this->linesOf(file: $file);
        foreach ($lines->chunk(self::AT_A_TIME) as $chunk) {
            $products = $this->productsOf(lines: $chunk, group: $group, sellerId: $sellerId);
            DB::transaction(function () use ($chunk, $products, $group, $sellerId, &$done): void {
                foreach ($chunk as $place => $cells) {
                    try {
                        $done[$this->take(cells: $cells, products: $products, group: $group, sellerId: $sellerId)]++;
                    } catch (WholesaleRefusedException $refused) {
                        $done['refused'][] = ['line' => $place + self::FIRST_LINE, 'code' => (string) ($cells[FullSheet::CODE] ?? ''), 'why' => $refused->getMessage()];
                    }
                }
            });
        }

        return $done;
    }

    /** @return array<string, string|float|int|null> */
    private function lineOf(WholesalePrice $price): array
    {
        $shown = static fn (float $stored): float => round(PriceInItsProductsMoney::shown(product: $price->product, stored: $stored), productPriceDecimals($price->product));

        return [
            FullSheet::CODE => $price->product->code,
            FullSheet::VARIANT => $price->variant,
            self::NAME => $price->product->nameForItsReader(),
            self::PUBLIC_PRICE => $shown($this->prices->publicPriceOf(product: $price->product, variant: $price->variant)),
            self::FROM => $price->from_quantity,
            self::PRICE => $shown($price->price),
        ];
    }

    /** @return Collection<int, array<string, string>> */
    private function linesOf(?UploadedFile $file): Collection
    {
        try {
            $rows = $file === null ? collect() : (new FastExcel())->import($file);
        } catch (Throwable) {
            throw WholesaleRefusedException::because('this_file_cannot_be_read_as_a_sheet');
        }
        if ($rows->isEmpty()) {
            throw WholesaleRefusedException::because('the_sheet_is_empty');
        }
        if ($rows->count() > self::MOST) {
            throw new WholesaleRefusedException(translate('a_sheet_holds_at_most_this_many_lines') . ' ' . number_format(self::MOST));
        }
        if (array_diff([FullSheet::CODE, self::PRICE], array_map(strval(...), array_keys($rows->first()))) !== []) {
            throw WholesaleRefusedException::because('the_columns_are_not_those_of_the_sheet');
        }

        return $rows->map(ReadingOfASheet::filled(...))->filter();
    }

    /**
     * @param Collection<int, array<string, string>> $lines
     * @return Collection<string, Collection<int, Product>> by their codes
     */
    private function productsOf(Collection $lines, WholesaleGroup $group, ?int $sellerId): Collection
    {
        return $this->codes->restrictToCountry(query: $this->prices->productsOf(sellerId: $sellerId), country: $group->storefront_country)
            ->whereIn('code', $lines->pluck(FullSheet::CODE)->filter()->unique()->values()->all())->with('digitalVariation')->get()
            ->groupBy(static fn (Product $product): string => mb_strtolower(trim((string) $product->code)))->toBase();
    }

    /**
     * @param array<string, string> $cells
     * @param Collection<string, Collection<int, Product>> $products
     * @return string which of the two was done
     */
    private function take(array $cells, Collection $products, WholesaleGroup $group, ?int $sellerId): string
    {
        $meant = $products->get(mb_strtolower($cells[FullSheet::CODE] ?? ''));
        if ($meant === null) {
            throw WholesaleRefusedException::because('there_is_no_product_with_this_code');
        }
        if ($meant->count() > 1) {
            throw WholesaleRefusedException::because('more_than_one_product_has_this_code');
        }
        $from = filter_var($cells[self::FROM] ?? 1, FILTER_VALIDATE_INT);
        if ($from === false) {
            throw WholesaleRefusedException::because('the_number_of_pieces_is_not_right');
        }

        $variant = $cells[FullSheet::VARIANT] ?? '';
        if (!isset($cells[self::PRICE])) {
            $taken = $this->prices->pricesOf(sellerId: $sellerId, group: $group)
                ->where(['product_id' => $meant->first()->id, 'variant' => $variant, self::FROM => $from])->delete();

            return $taken > 0 ? 'taken' : throw WholesaleRefusedException::because('the_line_has_no_price');
        }
        if (!is_numeric($cells[self::PRICE])) {
            throw WholesaleRefusedException::because('this_cell_holds_what_it_cannot');
        }
        $this->prices->write(group: $group, product: $meant->first(), sellerId: $sellerId, variant: $variant, fromQuantity: $from, price: (float) $cells[self::PRICE]);

        return 'written';
    }
}
