<?php

namespace App\Services\CustomerMessages;

use App\Events\ProductStockMoved;
use App\Models\CustomerMessage;
use App\Models\Product;
use App\Models\RestockProduct;
use App\Models\RestockProductCustomer;
use App\Models\Scopes\StillWaiting;
use App\Services\ProductService;
use App\Support\AfterTheAnswer;
use Illuminate\Support\Facades\DB;

/**
 * Answers those who asked to be told when something is there again.
 *
 * Asked after every move of a shelf, whoever moved it. Each request looks at its own shade, so what is there again answers those who waited for it, once, and leaves
 * the others waiting. While the messages to single customers are off, the notice every app already knows goes to the topic of the request, as it always did.
 */
final class StockCameBack
{
    /** A sweep answers what a writer that tells nobody put back; who asked longer ago than this has long bought elsewhere. */
    private const DAYS_SWEPT = 60;

    public function __construct(private readonly MessageOutbox $outbox)
    {
    }

    public function look(int $productId): void
    {
        $requests = RestockProduct::query()->where('product_id', $productId)->get();
        if ($requests->isEmpty()) {
            return;
        }
        $product = Product::query()->withoutGlobalScopes()->with('translations')->find($productId);
        if ($product === null) {
            return;
        }

        foreach ($requests as $request) {
            $isOffered = $request->variant === null || $request->variant === '' || self::shadeOf(product: $product, variant: $request->variant) !== null;
            if (self::isThere(product: $product, variant: $isOffered ? (string) $request->variant : '')) {
                $this->answer(request: $request->setRelation('product', $product), isOffered: $isOffered);
            }
        }
    }

    public function productStockMoved(ProductStockMoved $moved): void
    {
        if ($moved->after > max(0, $moved->before)) {
            $this->lookQuietly(productId: $moved->productId);
        }
    }

    /** Whoever fills a shelf is not held up by a notice that could not be written: the sweep of the hour finds it. */
    public function lookQuietly(int $productId): void
    {
        rescue(fn () => $this->look(productId: $productId));
    }

    public function sweep(): void
    {
        RestockProduct::query()
            ->where('restock_products.created_at', '>=', now()->subDays(self::DAYS_SWEPT))
            ->whereIn('product_id', Product::query()->withoutGlobalScopes()->where(['status' => 1, 'request_status' => 1])->where('current_stock', '>', 0)->select('id'))
            ->distinct()
            ->pluck('product_id')
            ->each(fn (mixed $productId) => $this->look(productId: (int) $productId));
    }

    /** Whether it can be bought now: the shade asked for, or the product itself where none was. */
    public static function isThere(Product $product, string $variant): bool
    {
        if ((int) $product->status !== 1 || (int) $product->request_status !== 1) {
            return false;
        }

        return $variant === '' ? (int) $product->current_stock > 0 : (int) (self::shadeOf(product: $product, variant: $variant)['qty'] ?? 0) > 0;
    }

    /** It was sold out again before the message left: the one who asked goes on waiting. */
    public function waitsAgain(CustomerMessage $message): void
    {
        if (!StillWaiting::isKept(table: 'restock_product_customers')) {
            return;
        }

        DB::transaction(static function () use ($message): void {
            $asked = RestockProductCustomer::query()->withoutGlobalScope(StillWaiting::class)->whereNotNull('told_at')->find($message->subject_id);
            $request = $asked === null ? null : RestockProduct::query()->withoutGlobalScope(StillWaiting::class)->find($asked->restock_product_id);
            if ($request === null) {
                return;
            }

            $open = RestockProduct::query()->where(['product_id' => $request->product_id, 'variant' => $request->variant])->first();
            if ($open !== null && RestockProductCustomer::query()->where(['restock_product_id' => $open->id, 'customer_id' => $asked->customer_id])->exists()) {
                return;
            }
            if ($open === null) {
                $request->forceFill(['told_at' => null])->save();
            }
            $asked->forceFill(['told_at' => null, 'restock_product_id' => ($open ?? $request)->id])->save();
        });
    }

    private function answer(RestockProduct $request, bool $isOffered): void
    {
        $isPersonal = $this->outbox->takes(kind: MessageKind::BackInStock);

        $isMine = DB::transaction(function () use ($request, $isPersonal, $isOffered): bool {
            if (!StillWaiting::isKept(table: 'restock_products')) {
                RestockProductCustomer::query()->where('restock_product_id', $request->id)->delete();

                return RestockProduct::query()->whereKey($request->id)->delete() === 1;
            }
            if (RestockProduct::query()->whereKey($request->id)->update(['told_at' => now()]) !== 1) {
                return false;
            }

            $waiting = RestockProductCustomer::query()->where('restock_product_id', $request->id)->get(['id', 'customer_id']);
            RestockProductCustomer::query()->whereKey($waiting->pluck('id'))->update(['told_at' => now()]);
            if ($isPersonal) {
                $market = MarketOfTheMessage::ofProduct(productId: $request->product_id);
                foreach ($waiting->unique('customer_id') as $asked) {
                    $this->outbox->put(
                        kind: MessageKind::BackInStock,
                        about: "restock:{$asked->id}:" . now()->getTimestampMs(),
                        customerId: (int) $asked->customer_id,
                        market: $market,
                        productId: (int) $request->product_id,
                        subjectId: (int) $asked->id,
                        facts: ['variant' => $isOffered ? (string) $request->variant : ''],
                    );
                }
            }

            return true;
        });

        if ($isMine && !$isPersonal) {
            AfterTheAnswer::run(static fn () => app(ProductService::class)->sendRestockProductNotification(restockRequest: $request, type: $isOffered ? 'restocked' : 'update'));
        }
    }

    /** @return array<string, mixed>|null */
    private static function shadeOf(Product $product, string $variant): ?array
    {
        $shades = is_array($product->variation) ? $product->variation : json_decode((string) $product->variation, true);

        return collect($shades)->first(static fn (mixed $shade): bool => is_array($shade) && ($shade['type'] ?? null) === $variant);
    }
}
