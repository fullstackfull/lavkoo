<?php

namespace App\Services\Catalog;

use App\Models\ArchivedProduct;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Services\Search\ProductSearchIndexer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What becomes of a product that is deleted after it was sold. It leaves the shop as any other does; its row, its words and its pictures are kept, so that
 * the orders it is in keep their picture and it can come back under the number they know it by.
 */
final class ProductArchive
{
    private const WORDS_OF = 'App\Models\Product';

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** Asked before the product and its words are deleted. True when it was kept, and then its pictures have to stay as well. */
    public function keepIfSold(Product $product): bool
    {
        if (!Schema::hasTable('archived_products') || !OrderDetail::where('product_id', $product->id)->exists()) {
            return false;
        }

        $row = (array) DB::table('products')->where('id', $product->id)->first();
        if ($row === []) {
            return false;
        }

        ArchivedProduct::updateOrCreate(['product_id' => $product->id], [
            'seller_id' => $product->added_by === 'seller' ? $product->user_id : null,
            'storefront_country' => $row['storefront_country'] ?? null,
            'name' => mb_substr((string) $row['name'], 0, 191),
            'code' => $row['code'] ?? null,
            'row' => $row,
            'words' => DB::table('translations')->where(['translationable_type' => self::WORDS_OF, 'translationable_id' => $product->id])->get(['locale', 'key', 'value'])->map(static fn (object $word): array => (array) $word)->all(),
            'by_name' => auth('admin')->user()?->name ?? auth('seller')->user()?->f_name,
        ]);

        return true;
    }

    /** Puts it back, hidden until somebody shows it. Null when it is back, or the reason why it cannot be. */
    public function restore(ArchivedProduct $kept): ?string
    {
        $refusal = DB::transaction(function () use ($kept): ?string {
            $kept = ArchivedProduct::whereKey($kept->id)->lockForUpdate()->first();
            if ($kept === null || DB::table('products')->where('id', $kept->product_id)->exists()) {
                return 'the_product_is_back_already';
            }
            $row = Arr::only($kept->row, Schema::getColumnListing('products'));
            if ($this->hasALaterOwner(codes: $row, country: $kept->storefront_country)) {
                return 'another_product_has_its_code_now';
            }

            DB::table('products')->insert(['status' => 0, 'updated_at' => now()] + $row);
            DB::table('translations')->where(['translationable_type' => self::WORDS_OF, 'translationable_id' => $kept->product_id])->delete();
            DB::table('translations')->insert(array_map(static fn (array $word): array => $word + ['translationable_type' => self::WORDS_OF, 'translationable_id' => $kept->product_id], $kept->words));
            $kept->delete();
            $this->audit->record(action: 'catalog.product_restored', subject: ['type' => self::WORDS_OF, 'id' => $kept->product_id], after: ['name' => $kept->name, 'code' => $kept->code], country: $kept->storefront_country);

            return null;
        });

        if ($refusal === null) {
            cacheRemoveByType(type: 'products');
            app(ProductSearchIndexer::class)->index(product: Product::withoutGlobalScopes()->findOrFail($kept->product_id));
        }

        return $refusal;
    }

    private function hasALaterOwner(array $codes, ?string $country): bool
    {
        $scope = app(ProductCodeScope::class);

        return (filled($codes['code'] ?? null) && $scope->isCodeTaken(code: $codes['code'], country: $country))
            || (filled($codes['barcode'] ?? null) && $scope->isBarcodeTaken(barcode: $codes['barcode'], country: $country));
    }
}
