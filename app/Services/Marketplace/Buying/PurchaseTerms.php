<?php

namespace App\Services\Marketplace\Buying;

use App\Contracts\Repositories\BuyingRepositoryInterface;
use App\Models\PurchaseTerm;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;

/** Keeps how a supplier sends a product of the house. A product has one usual supplier at most. */
final readonly class PurchaseTerms
{
    public function __construct(private BuyingRepositoryInterface $buying)
    {
    }

    public function save(int $productId, int $supplierId, ?int $smallestOrder, ?int $cartonOf, bool $isUsual): bool
    {
        if (!$this->buying->goodsOf(sellerId: null)->where('products.id', $productId)->exists() || !Supplier::ownedBy(null)->whereKey($supplierId)->exists()) {
            return false;
        }

        DB::transaction(static function () use ($productId, $supplierId, $smallestOrder, $cartonOf, $isUsual): void {
            if ($isUsual) {
                PurchaseTerm::query()->where('product_id', $productId)->update(['is_usual' => false]);
            }
            PurchaseTerm::updateOrCreate(
                ['product_id' => $productId, 'supplier_id' => $supplierId],
                ['smallest_order' => $smallestOrder, 'carton_of' => $cartonOf, 'is_usual' => $isUsual],
            );
        });

        return true;
    }
}
