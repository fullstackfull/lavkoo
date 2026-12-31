<?php

namespace App\Services\Marketplace;

use App\Events\OrderChangedStatus;
use App\Events\ProductStockMoved;
use App\Models\Order;
use App\Models\Product;
use App\Services\Catalog\ReorderPoint;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use Throwable;

/** What a writer without a model moved, told to the seller's own system as `SellerWebhookEventObserver` tells what a saved model did. */
final class TellTheSellersSystem
{
    public function __construct(private readonly SellerWebhookDispatcher $dispatcher, private readonly InventoryService $inventory)
    {
    }

    public function orderChangedStatus(OrderChangedStatus $moved): void
    {
        try {
            $order = Order::withoutGlobalScopes()->find($moved->orderId);
            if ($order !== null && $order->seller_is === 'seller' && $order->seller_id !== null) {
                $this->dispatcher->dispatch($order->seller_id, 'order.status_changed', [
                    'order_id' => $order->id,
                    'order_status' => $moved->status,
                    'previous_status' => $moved->previous,
                ], market: (string) $order->getAttribute(OrderStorefrontSnapshot::COLUMN));
            }
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /** Units sold, received, returned or corrected. */
    public function productStockMoved(ProductStockMoved $moved): void
    {
        if ($moved->after >= $moved->before) {
            return;
        }

        try {
            $product = Product::withoutGlobalScopes()->find($moved->productId);
            if ($product !== null && $product->added_by === 'seller' && $this->dispatcher->isAwaited(sellerId: $product->user_id, event: 'product.stock_low')) {
                $this->shelfWentDown(product: $product, before: $moved->before, after: $moved->after);
            }
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    /** Said once, when the shelf passes the seller's own threshold on its way down. */
    public function shelfWentDown(Product $product, int $before, int $after): void
    {
        // From the same place the low-stock detector reads it.
        $threshold = ReorderPoint::of(product: $product, otherwise: $this->inventory->stockLimitFor($product->user_id));

        if ($threshold > 0 && $before > $threshold && $after <= $threshold) {
            $this->dispatcher->dispatch($product->user_id, 'product.stock_low', [
                'product_id' => $product->id,
                'current_stock' => $after,
                'previous_stock' => $before,
                'threshold' => $threshold,
            ], market: (string) $product->getAttribute(StorefrontCatalog::COLUMN));
        }
    }
}
