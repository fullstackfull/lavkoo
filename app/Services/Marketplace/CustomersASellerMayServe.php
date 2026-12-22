<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\User;
use App\Services\Identity\CustomerColumns;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The customers one shop may be shown (A2-10): the ones it has served and the ones it added itself, and no one else's.
 *
 * Every customer lookup a seller has reads the whole `users` table. A seller who typed three letters into the order filter, the review
 * filter, the coupon picker or the till was answered with the name, the telephone number and the e-mail address of every customer of the
 * platform -- which after the six markets open is five other countries' customers as well as the ones who never bought from this shop.
 *
 * SERVED means an order: a shop has served a customer when an order of that customer names this shop (`orders.seller_id`, with
 * `seller_is = 'seller'`, which is the pair every order writer and the till itself set) and that order was placed by the CUSTOMER rather
 * than by a guest who happened to be given the same id (`is_guest = 0`). A customer belongs to no market, but an ORDER belongs to one
 * shop, which is why this can be narrow and exact where narrowing the admin panel's customer list by market cannot.
 *
 * ADDED means that this shop's own till or seller app made the account (`users.added_by_seller_id`). Without it a customer who was added a
 * minute ago could never be given a first order. The column is asked for before it is read ({@see CustomerColumns}), so a store that has
 * not run its migration narrows to the served ones alone.
 *
 * **One rule for the lists and for the ids.** A picker is narrowed by {@see narrow()}, and a screen that is handed an id asks the same rule:
 * the repository through its `servedBySeller` argument, everybody else through {@see mayServe()}. A customer the shop may not be shown is
 * answered exactly as an id nobody has, so the refusal says nothing about them. A till and a chat each know one more way to a customer:
 * {@see \App\Services\Pos\TillCustomers} and {@see mayWriteTo()}.
 *
 * **An order is not a way round it.** What a shop reads of its own orders names their buyers, and a guest's order names nobody who is
 * registered: {@see leaveGuestsWithoutACustomer()} for the rows of an answer, {@see searchesBuyersOnly()} for a search of them.
 *
 * **Off by default, and off is today's behaviour in every detail.** The switch exists because this takes something away that the screens
 * have always given: a shop no longer reads the customers of the shops beside it.
 *
 * It narrows WHICH customers, never which FIELDS: what one customer's row says to a seller is
 * {@see \App\Http\Resources\Seller\PosCustomerResource}'s.
 */
final class CustomersASellerMayServe
{
    public function __construct(private readonly CustomerColumns $columns)
    {
    }

    public function enabled(): bool
    {
        return (bool) config('gcc.seller.customers_served_only', false);
    }

    /**
     * Narrow a query of `users` to the customers this shop may be shown, or leave it exactly as it is.
     *
     * The conditions are an EXISTS over the shop's own orders and a column of the row itself rather than a join, so they add no row and no
     * column to what the caller selects -- every one of these lookups is a picker whose answer the screens read field by field.
     */
    public function narrow(EloquentBuilder $customers, ?int $sellerId): void
    {
        if ($this->isAskedOf($sellerId)) {
            $customers->where(fn (EloquentBuilder $customer) => $this->keepTheShopsOwn(customers: $customer, sellerId: $sellerId));
        }
    }

    /** Whether this shop may be shown the customer with this id. A customer of somebody else and an id nobody has are one answer. */
    public function mayServe(mixed $customerId, ?int $sellerId): bool
    {
        return !$this->isAskedOf($sellerId) || $this->isOneOf(
            customerId: $customerId,
            condition: fn (EloquentBuilder $customer) => $this->keepTheShopsOwn(customers: $customer, sellerId: $sellerId),
        );
    }

    /**
     * Whether this shop may open a conversation with this customer: one it may serve, or one who wrote to it first.
     *
     * A question about a product is asked before there is an order, and the shop has to be able to answer it. A line the SHOP wrote is no
     * invitation, so it opens nothing.
     */
    public function mayWriteTo(mixed $customerId, ?int $sellerId): bool
    {
        return !$this->isAskedOf($sellerId) || $this->isOneOf(
            customerId: $customerId,
            condition: fn (EloquentBuilder $customer) => $this->keepWhomTheShopMayWriteTo(customers: $customer, sellerId: $sellerId),
        );
    }

    /**
     * Narrow a query of `chattings` to the conversations this shop may open, or leave it exactly as it is: {@see mayWriteTo()} asked of a
     * list, so that no list names somebody whose conversation is then refused.
     */
    public function narrowConversations(EloquentBuilder $chats, ?int $sellerId): void
    {
        if ($this->isAskedOf($sellerId)) {
            $chats->whereIn('chattings.user_id', User::query()->select('users.id')->where(
                fn (EloquentBuilder $customer) => $this->keepWhomTheShopMayWriteTo(customers: $customer, sellerId: $sellerId),
            ));
        }
    }

    /**
     * Take away the customer that stands beside a GUEST's order, before a shop is answered with the order.
     *
     * `Order::customer()` joins `orders.customer_id` to `users.id`, and in a guest's order that column holds a number of `guest_users`. Both
     * tables count from 1, so the relation finds a registered customer who has nothing to do with the order. The guest is named by the
     * address of the order itself.
     *
     * @param iterable<Order|null> $orders
     */
    public function leaveGuestsWithoutACustomer(iterable $orders, ?int $sellerId): void
    {
        if (!$this->isAskedOf($sellerId)) {
            return;
        }

        foreach ($orders as $order) {
            if ($order?->is_guest) {
                $order->setRelation('customer', null);
            }
        }
    }

    /** Whether a search of this shop's orders by a customer's name or number leaves out the guests', for the reason given just above. */
    public function searchesBuyersOnly(?int $sellerId): bool
    {
        return $this->isAskedOf($sellerId);
    }

    /**
     * A customer this shop may not be shown, where a record of its own names them all the same: a coupon that was made for them, or a cart
     * for somebody whose number the cashier was told. The id, and the first letter of each name with the same three stars behind it, because
     * how long a name is says something about it.
     *
     * It is a copy that no table holds and that holds nothing else, so no screen can print more of them than that.
     */
    public function withOnlyAMaskedName(User $customer): User
    {
        $firstLetterOf = static fn (?string $name): string => mb_substr(trim((string) $name), 0, 1);

        return (new User())->forceFill(['id' => $customer->id] + array_map(
            static fn (string $firstLetter): string => $firstLetter === '' ? '' : $firstLetter . '***',
            ['f_name' => $firstLetterOf($customer->f_name), 'l_name' => $firstLetterOf($customer->l_name)],
        ));
    }

    /**
     * What a customer whom this shop adds is saved with, whatever the switch says: the shop, so that it may serve them before their first
     * order. Nothing at all while the column is not there.
     *
     * @return array<string, int>
     */
    public function markOfTheShopThatAdds(?int $sellerId): array
    {
        return $sellerId !== null && $this->columns->has(CustomerColumns::ADDED_BY_SELLER)
            ? [CustomerColumns::ADDED_BY_SELLER => $sellerId]
            : [];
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

    /** The rule is asked of a shop, and of nobody while it is off: the platform's own screens name no shop and read every customer. */
    private function isAskedOf(?int $sellerId): bool
    {
        return $sellerId !== null && $this->enabled();
    }

    /** @param callable(EloquentBuilder): void $condition */
    private function isOneOf(mixed $customerId, callable $condition): bool
    {
        return is_scalar($customerId) && User::query()->whereKey((int) $customerId)->where($condition(...))->exists();
    }

    private function keepWhomTheShopMayWriteTo(EloquentBuilder $customers, int $sellerId): void
    {
        $this->keepTheShopsOwn(customers: $customers, sellerId: $sellerId);
        $customers->orWhereExists(static fn (QueryBuilder $chats): QueryBuilder => $chats->selectRaw('1')
            ->from('chattings', 'written')
            ->whereColumn('written.user_id', 'users.id')
            ->where('written.seller_id', $sellerId)
            ->where('written.sent_by_customer', 1));
    }

    private function keepTheShopsOwn(EloquentBuilder $customers, int $sellerId): void
    {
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

        if ($this->columns->has(CustomerColumns::ADDED_BY_SELLER)) {
            $customers->orWhere('users.' . CustomerColumns::ADDED_BY_SELLER, $sellerId);
        }
    }
}
