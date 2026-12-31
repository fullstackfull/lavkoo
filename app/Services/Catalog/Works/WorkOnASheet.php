<?php

namespace App\Services\Catalog\Works;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Models\Product;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Models\Translation;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Catalog\Sheets\FullSheet;
use App\Services\Catalog\Sheets\LineAgainstItsProduct;
use App\Services\Catalog\Sheets\PicturesOfASheet;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Catalogue\ProductFacts;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\ProductReview\ProductChangeReview;
use App\Services\ProductService;
use App\Services\Search\ProductSearchIndexer;
use App\Services\StockClearanceProductService;
use App\Services\Storefront\StorefrontCatalog;
use Modules\TaxModule\app\Traits\VatTaxManagement;
use Symfony\Component\HttpFoundation\Response;

/** One line of a sheet that was brought: a product that begins, or what a line changes of one that is there. It is read against the product again as it is done. */
final class WorkOnASheet implements KindOfWork
{
    use VatTaxManagement;

    private const COLUMNS = ['name' => 'name', 'details' => 'details', FullSheet::BARCODE => 'barcode', 'unit' => 'unit', 'minimum_order_qty' => 'minimum_order_qty', 'status' => 'status',
        'refundable' => 'refundable', 'youtube_video_url' => 'video_url', 'discount_type' => 'discount_type', 'brand_id' => 'brand_id'];

    private const CATEGORIES = ['category_id', 'sub_category_id', 'sub_sub_category_id'];

    public function __construct(
        private readonly LineAgainstItsProduct $line,
        private readonly PicturesOfASheet $pictures,
        private readonly PiecesOfAProduct $pieces,
        private readonly ProductService $products,
        private readonly ProductRepositoryInterface $productRepo,
        private readonly ProductCodeScope $codes,
        private readonly InventoryService $inventory,
        private readonly ProductSearchIndexer $index,
        private readonly StockClearanceProductService $clearance,
        private readonly ProductChangeReview $review,
        private readonly ProductFacts $facts,
    ) {
    }

    public function do(ProductWork $work, ProductWorkLine $line): array
    {
        $cells = $line->asked['cells'];

        return $line->product_id === null ? $this->begin(work: $work, cells: $cells) : $this->change(work: $work, line: $line, cells: $cells, variant: $line->asked['variant'] ?? null);
    }

    public function takeBack(ProductWork $work, ProductWorkLine $line): array
    {
        return ['ok' => false, 'reason' => 'there_is_nothing_to_take_back'];
    }

    /** @param array<string, string> $cells */
    private function change(ProductWork $work, ProductWorkLine $line, array $cells, ?string $variant): array
    {
        $product = Product::withoutGlobalScopes()->with('translations')->whereKey($line->product_id)->lockForUpdate()->first();
        if (!$product) {
            return ['ok' => false, 'reason' => 'bulk_reason_product_not_found'];
        }

        $taxIds = FullSheet::taxesOf(productIds: [$product->id])[$product->id] ?? [];
        $plan = $this->line->changes(product: $product, cells: $cells, variant: $variant, taxIds: $taxIds);
        $reason = $plan['reason'] ?? ($variant === null ? $this->writeAsItsOwnerMay(work: $work, product: $product, change: $plan['change'], taxIds: $taxIds) : $this->writeKind(product: $product, variant: $variant, change: $plan['change']));
        if ($reason === null && isset($plan['change']['current_stock'])) {
            [$from, $to] = $plan['change']['current_stock'];
            $kind = $variant ?? PiecesOfAProduct::ITSELF;
            $reason = $this->pieces->move(work: $work, productId: $product->id, from: [$kind => (int) $from], to: [$kind => $to], reason: 'sheet_of_products');
        }

        return $reason === null ? ['ok' => true, 'change' => $plan['change']] : ['ok' => false, 'reason' => $reason, 'change' => ['column' => $plan['column']]];
    }

    /**
     * What the shop looks at first waits for its word when a seller changes it by a sheet, as it does when they change it on the page.
     *
     * @param array<string, array{0: mixed, 1: mixed}> $change
     * @param list<int> $taxIds
     */
    private function writeAsItsOwnerMay(ProductWork $work, Product $product, array $change, array $taxIds): ?string
    {
        if ($work->seller_id === null) {
            return $this->write(product: $product, change: $change, taxIds: $taxIds);
        }

        $reason = null;
        $this->review->saving(productId: $product->id, sellerId: $work->seller_id, source: 'sheet', from: null, save: function () use ($product, $change, $taxIds, &$reason): Response {
            $reason = $this->write(product: $product, change: $change, taxIds: $taxIds);

            return new Response();
        });

        return $reason;
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $change
     * @param list<int> $taxIds
     */
    private function write(Product $product, array $change, array $taxIds): ?string
    {
        if (isset($change[FullSheet::BARCODE]) && $this->codes->isBarcodeTaken(barcode: $change[FullSheet::BARCODE][1], country: $this->codes->countryOfProduct(product: $product), ignoreProductId: $product->id)) {
            return 'another_product_has_this_code';
        }

        $columns = [];
        foreach (array_intersect_key(self::COLUMNS, $change) as $column => $stored) {
            $columns[$stored] = $change[$column][1];
        }
        $isShare = FullSheet::isShare(type: $change['discount_type'][1] ?? $product->discount_type);
        if (isset($change['unit_price'])) {
            $columns['unit_price'] = $this->asStored(product: $product, amount: $change['unit_price'][1]);
        }
        if (isset($change['discount']) || isset($change['discount_type'])) {
            $discount = $change['discount'][1] ?? (FullSheet::isShare(type: $product->discount_type) ? (float) $product->discount : $this->asShown(product: $product, stored: (float) $product->discount));
            $columns['discount'] = $isShare ? $discount : $this->asStored(product: $product, amount: $discount);
        }
        if (array_intersect_key($change, array_flip(self::CATEGORIES)) !== []) {
            $categories = array_map(static fn (string $column): int => (int) ($change[$column][1] ?? $product->{$column}), array_combine(self::CATEGORIES, self::CATEGORIES));
            $named = array_filter(array_values($categories));
            $columns += $categories + ['category_ids' => json_encode(array_map(static fn (int $id, int $level): array => ['id' => (string) $id, 'position' => $level + 1], $named, array_keys($named)))];
        }
        if (isset($change['thumbnail'])) {
            $columns += ['thumbnail' => $this->pictures->namedIn(column: 'thumbnail', cell: $change['thumbnail'][1])[0] ?? 'def.png', 'thumbnail_storage_type' => PicturesOfASheet::disk()];
        }
        if (isset($change['images'])) {
            $columns['images'] = PicturesOfASheet::asStored(names: $this->pictures->namedIn(column: 'images', cell: $change['images'][1]) ?? []);
        }

        $this->translate(product: $product, words: array_map(static fn (array $one): string => (string) $one[1], $change));
        $product->unsetRelation('translations')->forceFill($columns)->save();
        $this->facts->keepWhatALineBrought(product: $product, cells: array_map(static fn (array $one): string => (string) $one[1], $change));
        if (isset($change['tax_ids'])) {
            self::getUpdateTaxData(taxableType: Product::class, taxableId: $product->id, taxIds: LineAgainstItsProduct::taxIdsIn(cell: $change['tax_ids'][1]), oldTaxIds: $taxIds);
        }
        if (array_intersect_key($change, ['unit_price' => 1, 'discount' => 1]) !== []) {
            $this->clearance->deactivateWhenTheDiscountNowExceedsTheLowestPrice(product: $product);
        }

        return null;
    }

    /** @param array<string, array{0: mixed, 1: mixed}> $change */
    private function writeKind(Product $product, string $variant, array $change): ?string
    {
        if (isset($change['unit_price'])) {
            $price = $this->asStored(product: $product, amount: $change['unit_price'][1]);
            $product->forceFill(['variation' => json_encode(array_map(static fn (array $kind): array => $kind['type'] === $variant ? ['price' => $price] + $kind : $kind, FullSheet::kindsOf(product: $product)))])->save();
        }

        return null;
    }

    /** @param array<string, string> $cells */
    private function begin(ProductWork $work, array $cells): array
    {
        $country = $work->settings['country'] ?? null;
        $code = $cells[FullSheet::CODE] ?? $this->products->getUniqueProductSKUCode(country: $country);
        if ($this->codes->isCodeTaken(code: $code, country: $country) || (isset($cells[FullSheet::BARCODE]) && $this->codes->isBarcodeTaken(barcode: $cells[FullSheet::BARCODE], country: $country))) {
            return ['ok' => false, 'reason' => 'another_product_has_this_code', 'change' => ['column' => FullSheet::CODE]];
        }

        $pictures = $this->pictures->namedIn(column: 'images', cell: $cells['images'] ?? '') ?: ['def.png'];
        $row = $this->products->newRowOfASheet(
            cells: $cells + ['discount_type' => 'flat', 'minimum_order_qty' => 1, 'status' => 1],
            addedBy: $work->seller_id ? 'seller' : 'admin', ownerId: $work->seller_id ?? $work->admin_id, shopId: $work->settings['shop_id'], country: $country, code: $code,
        );
        $id = $this->productRepo->addArrayAndGetIds(data: [[
            'barcode' => $cells[FullSheet::BARCODE] ?? null, 'images' => PicturesOfASheet::asStored(names: $pictures), 'thumbnail_storage_type' => PicturesOfASheet::disk(),
        ] + $row + ($country === null ? [] : [StorefrontCatalog::COLUMN => $country])])[0];

        $product = Product::withoutGlobalScopes()->findOrFail($id);
        $this->translate(product: $product, words: $cells);
        $this->facts->keepWhatALineBrought(product: $product, cells: $cells);
        self::getAddTaxData(taxableType: Product::class, taxableId: $id, taxIds: LineAgainstItsProduct::taxIdsIn(cell: $cells['tax_ids'] ?? ''));
        $this->inventory->recordWhatAnImportBrought(productIds: [$id], by: $work->seller_id ? ['seller', $work->seller_id] : ['admin', $work->admin_id]);
        $this->index->index($product);

        return ['ok' => true, 'product_id' => $id, 'change' => array_map(static fn (string $cell): array => [null, $cell], array_intersect_key($cells, array_flip(['name', 'unit_price', 'current_stock'])))];
    }

    /** @param array<string, string> $words the cells by their columns */
    private function translate(Product $product, array $words): void
    {
        foreach ($words as $column => $word) {
            $translation = FullSheet::translationOf(column: $column);
            if ($translation !== null) {
                Translation::updateOrInsert(['translationable_type' => Product::class, 'translationable_id' => $product->id] + $translation, ['value' => $word]);
            }
        }
    }

    private function asStored(Product $product, float|int|string $amount): float
    {
        return withinTheMarketOfProduct(product: $product, callback: static fn (): float => (float) PostedProductFigures::asStored(converted: currencyConverter(amount: $amount)));
    }

    private function asShown(Product $product, float $stored): float
    {
        return withinTheMarketOfProduct(product: $product, callback: static fn (): float => (float) usdToDefaultCurrency(amount: $stored));
    }
}
