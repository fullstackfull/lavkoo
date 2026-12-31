<?php

namespace App\Observers;

use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Models\Product;
use App\Models\ProductPriceChange;
use App\Services\AuditLogger;
use App\Services\AuditTrail;
use App\Services\Marketplace\PriceChangeRecorder;
use Illuminate\Support\Arr;

/**
 * Writes down who made, changed, showed, hid or deleted a product, one product at a time. A work over many products keeps one line of its own, a
 * supplier's feed keeps its own record, and what only moved the stock has the movements.
 */
class ProductTrailObserver
{
    /** What the movements of the stock tell already, and what is worked out from the rest. */
    private const TOLD_ELSEWHERE = ['current_stock', 'variation', 'visit_count', 'temp_shipping_cost', 'is_shipping_cost_updated'];

    /** What a line says of a product that is new or gone: enough to know which one it was. */
    private const KNOWN_BY = ['name', 'code', 'unit_price', 'current_stock', 'status', 'request_status', 'added_by', 'user_id', 'category_id', 'brand_id'];

    private const MANY_AT_ONCE = [
        ProductPriceChange::SOURCE_IMPORT, ProductPriceChange::SOURCE_BULK_JOB, ProductPriceChange::SOURCE_AUTOMATION, ProductPriceChange::SOURCE_PROMOTION,
    ];

    /** Its door signs nobody in and names nobody on the request; only the shop itself gets through to its products. */
    private const OLDER_SELLER_APP = 'api/v2/seller/*';

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function created(Product $product): void
    {
        $this->write(product: $product, event: 'created', after: Arr::only($product->getAttributes(), self::KNOWN_BY));
    }

    public function updated(Product $product): void
    {
        $changed = Arr::except($product->getChanges(), self::TOLD_ELSEWHERE);
        if (AuditTrail::summarise($changed) === []) {
            return;
        }

        $this->write(product: $product, event: 'updated', before: array_intersect_key($product->getRawOriginal(), $changed), after: $changed);
    }

    public function deleted(Product $product): void
    {
        $this->write(product: $product, event: 'deleted', before: Arr::only($product->getAttributes(), self::KNOWN_BY));
    }

    private function write(Product $product, string $event, ?array $before = null, ?array $after = null): void
    {
        if (in_array(PriceChangeRecorder::declaredSource(), self::MANY_AT_ONCE, true) || !$this->somebodyAsked()) {
            return;
        }

        $this->audit->record(
            action: 'catalog.product_' . $event,
            subject: $product,
            before: $before === null ? null : AuditTrail::summarise($before),
            after: $after === null ? null : AuditTrail::summarise($after),
            context: ['name' => mb_substr((string) $product->getRawOriginal('name', $product->getAttributes()['name'] ?? ''), 0, 120)],
            country: $product->getAttributes()['storefront_country'] ?? null,
            actor: request()->is(self::OLDER_SELLER_APP) ? ['type' => 'seller', 'id' => $product->user_id, 'name' => $product->seller?->f_name] : null,
        );
    }

    private function somebodyAsked(): bool
    {
        return auth('admin')->check() || auth('seller')->check() || request()->attributes->has(SellerApiAuthMiddleware::PRINCIPAL) || request()->is(self::OLDER_SELLER_APP);
    }
}
