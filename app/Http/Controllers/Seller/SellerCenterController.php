<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Models\Product;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerPrincipal;
use Closure;
use Illuminate\Http\Request;

/**
 * Shared plumbing for every Seller Center screen.
 *
 * The principal is resolved once by `SellerCenterContext` and read here, so a controller never
 * decides for itself who is acting — and never reaches for `auth('seller')` directly, which would
 * quietly give a staff member the owner's authority.
 */
abstract class SellerCenterController extends Controller
{
    protected function principal(Request $request): SellerPrincipal
    {
        $principal = $request->attributes->get(SellerApiAuthMiddleware::PRINCIPAL);

        // The context middleware runs on the whole group, so an absent principal is a wiring
        // mistake rather than a permission problem — and one that must not degrade into owner.
        abort_unless($principal instanceof SellerPrincipal, 403);

        return $principal;
    }

    protected function sellerId(Request $request): int
    {
        return $this->principal($request)->sellerId();
    }

    /**
     * Work done with the markets and the permissions the person signed in holds now, for the services that are shared with the seller's app and read what the app's
     * own gate binds. Nobody who is not limited to some markets is held to anything.
     *
     * @template TResult
     *
     * @param  Closure(SellerPrincipal): TResult  $work
     * @return TResult
     */
    protected function held(Request $request, Closure $work, ?string $needs = null): mixed
    {
        return app(SellerMarketScope::class)->asHeldBy(principal: $this->principal($request), work: static function (SellerPrincipal $principal) use ($work, $needs): mixed {
            abort_unless($needs === null || $principal->can($needs), 403);

            return $work($principal);
        });
    }

    /** How many rows a page of a list holds, as its foot offers them. */
    protected function rowsOfAPage(Request $request): int
    {
        return max(1, min((int) $request->query('size', 25), 100));
    }

    /**
     * Which of the seven data states a list is in (handoff 11 §1).
     *
     * The distinction that matters is `empty` versus `no_results`: "you have no orders yet" and
     * "your filters exclude all 218 of your orders" need different copy and different actions, and
     * collapsing them is the single most common way a list lies to its reader.
     */
    protected function listState(int $count, bool $filtered, bool $failed = false): string
    {
        if ($failed) {
            return 'error';
        }
        if ($count > 0) {
            return 'normal';
        }

        return $filtered ? 'no_results' : 'empty';
    }

    /**
     * What a list shows of its goods, by the number of the product.
     *
     * @param  iterable<int, int|string|null>  $productIds
     * @return array<int, mixed>
     */
    protected function picturesOf(iterable $productIds): array
    {
        return array_map(static fn (Product $product) => $product->thumbnail_full_url, $this->productsById($productIds));
    }

    /**
     * @param  iterable<int|string|null>  $productIds
     * @return array<int, Product>
     */
    protected function productsById(iterable $productIds): array
    {
        $ids = collect($productIds)->filter()->unique()->values();

        return $ids->isEmpty() ? [] : Product::whereIn('id', $ids)->get()->keyBy('id')->all();
    }
}
