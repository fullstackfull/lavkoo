<?php

namespace App\Services\Catalog\Sheets;

use App\Models\Product;
use App\Services\Catalog\WhatACategoryAsksOfAProduct;
use App\Services\Catalog\Works\PiecesOfAProduct;
use App\Services\Catalogue\ProductFacts;
use App\Services\Marketplace\ProductSuspension;

/**
 * What one line of a sheet would change of the product it is about. An empty cell leaves what stands, and so does one that says what stands already.
 *
 * Before and after are said as the sheet says them, in the money the product is sold in.
 */
final class LineAgainstItsProduct
{
    private const FIGURES = ['unit_price', 'discount', 'current_stock', 'minimum_order_qty', 'status', 'refundable', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'brand_id'];

    private const OF_A_KIND = ['unit_price', 'current_stock'];

    private const LONGEST = ['name' => 255, 'unit' => 191, 'youtube_video_url' => 150, FullSheet::BARCODE => 64, 'thumbnail' => 255];

    public function __construct(
        private readonly FullSheet $sheet,
        private readonly ShopsLists $lists,
        private readonly PicturesOfASheet $pictures,
        private readonly PiecesOfAProduct $pieces,
        private readonly ProductSuspension $suspension,
        private readonly WhatACategoryAsksOfAProduct $categoryAsks,
        private readonly ProductFacts $facts,
    ) {
    }

    /**
     * @param array<string, string> $cells the filled cells of the line
     * @param list<int> $taxIds
     * @return array{change: array<string, array{0: string|int|float|null, 1: string|int|float|null}>, reason: ?string, column: ?string}
     */
    public function changes(Product $product, array $cells, ?string $variant, array $taxIds): array
    {
        $stands = collect($this->sheet->linesOf(product: $product, taxIds: $taxIds))->firstWhere(FullSheet::VARIANT, $variant);
        if ($stands === null) {
            return self::refused(reason: 'the_product_has_no_such_kind', column: FullSheet::VARIANT);
        }

        $change = [];
        foreach ($cells as $column => $cell) {
            if (!in_array($column, FullSheet::columns(), true) || in_array($column, [FullSheet::CODE, FullSheet::VARIANT, 'variant_code', FullSheet::STOCK_WAS], true) || ($variant !== null && !in_array($column, self::OF_A_KIND, true))) {
                continue;
            }
            $was = $stands[$column] ?? null;
            if ($column === 'current_stock' && isset($cells[FullSheet::STOCK_WAS]) && is_numeric($cell) && is_numeric($cells[FullSheet::STOCK_WAS]) && $was !== null) {
                $cell = (string) ((int) $was + (int) $cell - (int) $cells[FullSheet::STOCK_WAS]);
            }
            if ($this->isTheSame(column: $column, was: $was, cell: $cell)) {
                continue;
            }
            $reason = $this->faultOf(column: $column, cell: $cell);
            if ($reason !== null) {
                return self::refused(reason: $reason, column: $column);
            }
            $change[$column] = [$was, self::asSaid(column: $column, cell: $cell)];
        }

        $reason = $this->whyNot(product: $product, change: $change, stands: $stands, variant: $variant);

        return $reason === null ? ['change' => $change, 'reason' => null, 'column' => null] : self::refused(...$reason);
    }

    /** Why a cell cannot be taken, whatever product it is for. */
    public function faultOf(string $column, string $cell): ?string
    {
        $isWhole = preg_match('/^\d{1,9}$/', $cell) === 1;
        $isTaken = match ($column) {
            'unit_price' => is_numeric($cell) && (float) $cell > 0,
            'discount' => is_numeric($cell) && (float) $cell >= 0,
            'current_stock' => preg_match('/^-?\d{1,9}$/', $cell) === 1,
            'minimum_order_qty' => $isWhole && (int) $cell > 0,
            'status', 'refundable' => in_array($cell, ['0', '1'], true),
            'discount_type' => $cell === 'flat' || FullSheet::isShare(type: $cell),
            'category_id', 'sub_category_id', 'sub_sub_category_id' => $isWhole && $this->lists->hasCategory(column: $column, id: (int) $cell),
            'brand_id' => $isWhole && $this->lists->hasBrand(id: (int) $cell),
            'tax_ids' => preg_match('/^\d+(\s*,\s*\d+)*$/', $cell) === 1 && $this->lists->haveTaxes(ids: self::taxIdsIn(cell: $cell)),
            'thumbnail', 'images' => $this->pictures->namedIn(column: $column, cell: $cell) !== null,
            default => $this->facts->hasWhatACellNames(column: $column, cell: $cell),
        };
        if (!$isTaken) {
            return str_starts_with($column, ProductFacts::COLUMN) || in_array($column, ['category_id', 'sub_category_id', 'sub_sub_category_id', 'brand_id', 'tax_ids', 'thumbnail', 'images'], true) ? 'the_shop_has_nothing_by_that_name' : 'this_cell_holds_what_it_cannot';
        }

        return mb_strlen($cell) > (self::LONGEST[$column] ?? PHP_INT_MAX) ? 'this_cell_is_too_long' : null;
    }

    /** @return list<int> */
    public static function taxIdsIn(string $cell): array
    {
        $ids = array_values(array_unique(array_map(intval(...), array_filter(explode(',', $cell), static fn (string $id): bool => trim($id) !== ''))));
        sort($ids);

        return $ids;
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $change
     * @param array<string, mixed> $stands
     * @return array{reason: string, column: string}|null
     */
    private function whyNot(Product $product, array $change, array $stands, ?string $variant): ?array
    {
        $now = static fn (string $column): mixed => $change[$column][1] ?? $stands[$column] ?? null;

        if (array_intersect_key($change, ['unit_price' => 1, 'discount' => 1, 'discount_type' => 1]) !== []) {
            $itself = $variant === null ? $stands : $this->sheet->linesOf(product: $product, taxIds: [])[0];
            $discount = (float) ($variant === null ? $now('discount') : $itself['discount']);
            $isShare = FullSheet::isShare(type: $variant === null ? $now('discount_type') : $itself['discount_type']);
            $prices = $variant === null ? [(float) $now('unit_price'), ...array_column(array_slice($this->sheet->linesOf(product: $product, taxIds: []), 1), 'unit_price')] : [(float) $now('unit_price')];
            if ($isShare ? $discount > 100 : $discount > 0 && $discount >= min($prices)) {
                return ['reason' => 'bulk_reason_discount_not_below_price', 'column' => 'discount'];
            }
            if ($product->product_type === 'digital' && isset($change['unit_price']) && $product->digitalVariation()->exists()) {
                return ['reason' => 'the_prices_of_its_files_are_set_on_its_page', 'column' => 'unit_price'];
            }
        }
        if (isset($change['category_id']) && array_diff_key($this->categoryAsks->missingOf(categoryId: $change['category_id'][1], attributes: $product->attributes, productType: $product->product_type), $this->categoryAsks->missingOn(product: $product)) !== []) {
            return ['reason' => 'this_category_asks_for_choices_that_are_set_on_the_page_of_the_product', 'column' => 'category_id'];
        }
        if (isset($change['images']) && json_decode((string) $product->getRawOriginal('color_image'), true)) {
            return ['reason' => 'the_pictures_of_its_colours_are_set_on_its_page', 'column' => 'images'];
        }
        if (isset($change['status']) && $change['status'][1] === 1) {
            if ((int) $product->request_status !== 1) {
                return ['reason' => 'Product_must_be_approved', 'column' => 'status'];
            }
            if ($this->suspension->holds(productId: $product->id)) {
                return ['reason' => 'the_administration_suspended_this_product_and_only_it_can_put_it_back_on_sale', 'column' => 'status'];
            }
        }
        if (isset($change['current_stock'])) {
            $before = $this->pieces->of(product: $product);
            $kind = $variant ?? PiecesOfAProduct::ITSELF;
            if (!array_key_exists($kind, $before) && $product->product_type !== 'digital') {
                return ['reason' => 'its_stock_is_written_beside_each_of_its_kinds', 'column' => 'current_stock'];
            }
            $reason = $this->pieces->whyNot(product: $product, before: $before, after: [$kind => $change['current_stock'][1]] + $before);

            return $reason === null ? null : ['reason' => $reason, 'column' => 'current_stock'];
        }

        return null;
    }

    private function isTheSame(string $column, mixed $was, string $cell): bool
    {
        return match (true) {
            in_array($column, self::FIGURES, true) => is_numeric($cell) && abs((float) $was - (float) $cell) < .0005,
            $column === 'tax_ids' => preg_match('/^[\d\s,]+$/', $cell) === 1 && self::taxIdsIn(cell: (string) $was) === self::taxIdsIn(cell: $cell),
            $column === 'images' => (string) $was === implode(',', array_map(trim(...), explode(',', $cell))),
            $column === 'discount_type' => $was === 'percent' ? FullSheet::isShare(type: $cell) : $was === $cell,
            default => self::plain((string) $was) === self::plain($cell),
        };
    }

    private static function plain(string $text): string
    {
        return trim(str_replace(["\r\n", "\r", '_x000D_'], ["\n", "\n", ''], $text));
    }

    private static function asSaid(string $column, string $cell): string|int|float
    {
        return match (true) {
            in_array($column, ['unit_price', 'discount'], true) => (float) $cell,
            in_array($column, self::FIGURES, true) => (int) $cell,
            $column === 'tax_ids' => implode(',', self::taxIdsIn(cell: $cell)),
            $column === 'discount_type' => FullSheet::isShare(type: $cell) ? 'percent' : 'flat',
            default => $cell,
        };
    }

    /** @return array{change: array{}, reason: string, column: ?string} */
    private static function refused(string $reason, ?string $column): array
    {
        return ['change' => [], 'reason' => $reason, 'column' => $column];
    }
}
