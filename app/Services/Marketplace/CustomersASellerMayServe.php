<?php

namespace App\Services\Marketplace;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The customers one shop may be shown by name (A2-10): the ones it has served, and no one else's.
 *
 * Every customer lookup a seller has reads the whole `users` table. A seller who typed three letters into the order filter, the review
 * filter, the coupon picker or the till was answered with the name, the telephone number and the e-mail address of every customer of the
 * platform -- which after the six markets open is five other countries' customers as well as the ones who never bought from this shop.
 * `CustomerRepository::getCustomerNameList()` carries no seller condition, and the two seller API lookups query `User` with none either.
 *
 * SERVED means an order: a shop has served a customer when an order of that customer names this shop (`orders.seller_id`, with
 * `seller_is = 'seller'`, which is the pair every order writer and the till itself set) and that order was placed by the CUSTOMER rather
 * than by a guest who happened to be given the same id (`is_guest = 0`). That rule is the shop's OWN rows and needs no new
 * table, no new column and no migration -- which is why this can be narrow and exact where narrowing the admin panel's customer list by
 * market cannot: a customer belongs to no market, but an ORDER belongs to one shop.
 *
 * **Off by default, and off is today's behaviour in every detail.** The switch exists because this takes something away that the screens
 * have always given: a seller cannot pick a customer they have never sold to, so the till's customer search no longer finds somebody who
 * shopped elsewhere on the platform and the seller adds them instead (`POST api/v3/seller/pos/customer-store`, which this does not touch).
 * Whether that trade is right is the owner's, and it is written up in the A2 tracker; until then nothing changes.
 *
 * It narrows WHICH customers, never which FIELDS: what one customer's row says to a seller is {@see \App\Http\Resources\Seller\PosCustomerResource}'s.
 */
final class CustomersASellerMayServe
{
    public function enabled(): bool
    {
        return (bool) config('gcc.seller.customers_served_only', false);
    }

    /**
     * Narrow a query of `users` to the customers this shop has served, or leave it exactly as it is.
     *
     * The condition is an EXISTS over the shop's own orders rather than a join, so it adds no row and no column to what the caller
     * selects -- every one of these lookups is a picker whose answer the screens read field by field.
     */
    public function narrow(EloquentBuilder $customers, ?int $sellerId): void
    {
        if (!$this->enabled() || $sellerId === null) {
            return;
        }

        $customers->whereExists(static function (QueryBuilder $orders) use ($sellerId): void {
            $orders->selectRaw('1')
                ->from('orders')
                ->whereColumn('orders.customer_id', 'users.id')
                // A GUEST order of this shop is not a customer it has served. `guest_users` counts from 1 as `users` does and a guest
                // checkout files its order under that counter's value in this same column, so an id matched by `customer_id` alone names
                // a registered customer AND a guest -- and the match would hand the shop the name, telephone number and e-mail address
                // of somebody it never sold to, which is the one thing this gate exists to refuse. `is_guest = 0` is the other half of
                // the question, which `Order::ownedByCustomer()` asks of a value where this asks it of a column.
                ->where('orders.is_guest', 0)
                ->where('orders.seller_is', 'seller')
                ->where('orders.seller_id', $sellerId);
        });
    }

    /**
     * The shop of a VENDOR PANEL request.
     *
     * The panel signs a staff member in as their employer -- `auth('seller')` is the shop and `session('seller_staff_id')` is the person
     * ({@see SellerMarketScope}) -- so this is the shop whichever of the two is at the screen, which is what the rule is about.
     */
    public function panelSeller(): ?int
    {
        $seller = Auth::guard('seller')->user();

        return $seller instanceof Authenticatable ? (int) $seller->getAuthIdentifier() : null;
    }

    /** The shop of a SELLER API request, as its middleware resolved it: the same id the orders of that shop carry. */
    public function apiSeller(Request $request): ?int
    {
        $seller = $request->seller ?? null;

        return isset($seller->id) ? (int) $seller->id : null;
    }
}
