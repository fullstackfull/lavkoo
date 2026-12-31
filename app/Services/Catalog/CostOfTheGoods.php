<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Money\TheStoresExchangeRate;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Utils\Convert;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What one unit of a product cost the shop that sells it: `products.purchase_price`, held in the unit its price is held in, and 0 while nobody knows it.
 *
 * Goods that are received make it a weighted average over the units on the shelf, not the last cost: one dear delivery does not make the cheap units beside it dear.
 *
 * Nobody but its shop and the staff may read it ({@see ProductAsOthersReadIt}); on the panel it is shown to who works with the costs.
 */
final class CostOfTheGoods
{
    public const FIELD = 'cost_of_one';

    /** The figure the page was opened with: a cost nobody typed over keeps what a delivery made of it meanwhile. */
    public const FIELD_AS_OPENED = 'opened_cost_of_one';

    public const RULE = 'nullable|numeric|min:0';

    public const PERMISSION = 'operational_costs';

    private const COLUMN = 'purchase_price';

    private const DECIMALS_KEPT = 12;

    public function __construct(private readonly StaffModuleAccess $access, private readonly StorefrontCurrency $currencies)
    {
    }

    /** @param string|null $country where the product is sold, and null for one that is not saved yet: every country of the employee is then asked */
    public function mayBeSeen(?string $country): bool
    {
        return $this->access->inCountry(admin: auth('admin')->user(), country: $country, permissions: [self::PERMISSION]);
    }

    /** Whether the product page shows it: only for goods of the house, whose cost is not a vendor's own business. */
    public function isOnThePageOf(?Product $product): bool
    {
        return ($product === null || $product->added_by === 'admin') && $this->mayBeSeen(country: $product === null ? null : ProductCountry::ofProduct(productId: $product->id));
    }

    /** The cost as the page shows it, in the money the price beside it is typed in; empty while it is not known. */
    public function forThePage(?Product $product): string
    {
        $cost = (float) $product?->purchase_price;

        return $cost > 0 ? (string) withinTheMarketOfProduct(product: $product, callback: static fn (): float|int => usdToDefaultCurrencyForEditing(amount: $cost)) : '';
    }

    /**
     * Units of an order to a supplier came in. The caller holds the row's lock and hands it over as it was before them.
     *
     * An order in another money, in none, without a cost, or of another shop than the product's says nothing about it: no amount is converted here.
     */
    public function received(object $shelf, int $units, PurchaseOrderItem $line, PurchaseOrder $order): void
    {
        $isOfTheSameShop = $order->seller_id === null ? $shelf->added_by === 'admin' : $shelf->added_by === 'seller' && (int) $shelf->user_id === $order->seller_id;
        $money = CurrencyCode::canonical($order->currency);
        if (!$isOfTheSameShop || $units < 1 || (float) $line->unit_cost <= 0 || $money === null || $money !== $this->moneyOf(product: $shelf)) {
            return;
        }

        $came = $this->asStored(product: $shelf, typed: (float) $line->unit_cost);
        if ($came === null) {
            return;
        }

        $known = (float) $shelf->purchase_price;
        $stood = $known > 0 ? max(0, (int) $shelf->current_stock) : 0;
        DB::table('products')->where('id', $shelf->id)->update([self::COLUMN => round(($stood * $known + $units * $came) / ($stood + $units), self::DECIMALS_KEPT)]);
    }

    /** A cost typed on the product page. Whoever may not see it has no say, and neither has a page nobody changed it on. */
    public function typed(Request $request, Product $product): void
    {
        $typed = trim((string) $request->input(self::FIELD));
        if (!$request->has(self::FIELD) || $typed === trim((string) $request->input(self::FIELD_AS_OPENED)) || !$this->isOnThePageOf(product: $product)) {
            return;
        }

        $cost = $this->asStored(product: $product, typed: (float) $typed);
        if ($cost !== null) {
            DB::table('products')->where('id', $product->id)->update([self::COLUMN => $cost]);
        }
    }

    /** The code of the money a product is priced in. */
    private function moneyOf(object $product): ?string
    {
        return CurrencyCode::canonical(withinTheMarketOfProduct(product: $product, callback: fn (): ?string => $this->currencies->currencyCodeInForce() ?? $this->currencies->platformCurrencyCode()));
    }

    /** An amount in the product's own money, in the unit its price is stored in; null where the store holds no rate for that unit. */
    private function asStored(object $product, float $typed): float|int|null
    {
        return withinTheMarketOfProduct(product: $product, callback: static fn (): float|int|null => TheStoresExchangeRate::isUsable()
            ? PostedProductFigures::asStored(converted: Convert::toStoredUnits($typed))
            : null);
    }
}
