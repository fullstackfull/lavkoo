<?php

namespace App\Services\Staff;

use App\Models\LoyaltyPointTransaction;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Review;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Which customers the filter of a market's list names (GCC-14, g:254).
 *
 * A customer belongs to no country, so the list of customers needs the role of every country of an employee. The orders, their transactions,
 * the reviews, the wallet and the points are lists of a market and open with the role of one, and each carries a filter that names the
 * customers of the platform, most of them with their telephone numbers. So once the role of a country takes the module of the list away, its
 * filter names the customers who have a row in that list and no others: whom the employee reads there already, and all it could find.
 *
 * It is for the filter of a list. A form that is about to do something for a customer (the till, a coupon) offers every one of them: a
 * customer has one account on the platform and may buy in a market they have never bought in.
 */
final class StaffCustomerPickers
{
    /** @var array<class-string, string> what each list is narrowed by; the reviews are narrowed with their products, as soon as a request is bound */
    private const SUBJECTS = [
        Order::class => StaffCountryScope::SUBJECT_ORDERS,
        OrderTransaction::class => StaffCountryScope::SUBJECT_ORDER_TRANSACTIONS,
        WalletTransaction::class => StaffCountryScope::SUBJECT_WALLET_TRANSACTIONS,
        LoyaltyPointTransaction::class => StaffCountryScope::SUBJECT_LOYALTY_TRANSACTIONS,
    ];

    public function __construct(private readonly StaffModuleAccess $access, private readonly StaffCountryScope $scope)
    {
    }

    /** Whether the role of a country takes the module of this request away, and with it the customers of that country. */
    public function areNarrowed(Request $request): bool
    {
        foreach (StaffModuleAccess::modulesOf(request: $request) as $anyOf) {
            if (!$this->access->noCountryTakesAway(admin: auth('admin')->user(), permissions: $anyOf)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Collection<int, mixed> $customers rows that carry the id of a customer
     * @param class-string $list the model of the rows the filter is of
     * @return Collection<int, mixed>
     */
    public function keepThoseOf(Request $request, Collection $customers, string $list): Collection
    {
        $known = $this->idsOf(request: $request, list: $list)?->flip();

        return $known === null ? $customers : $customers->filter(static fn (mixed $customer): bool => $known->has(data_get($customer, 'id')))->values();
    }

    /**
     * The customers an employee may choose from in the filter of this list, or null when that is everybody.
     *
     * @return Collection<int, int>|null
     */
    public function idsOf(Request $request, string $list): ?Collection
    {
        if (!$this->areNarrowed(request: $request)) {
            return null;
        }

        if (isset(self::SUBJECTS[$list])) {
            $this->scope->narrowTo(request: $request, subjects: [self::SUBJECTS[$list]]);
        }

        return $this->customersOf(list: $list)->whereNotNull()->values();
    }

    /** The one customer an export was filtered to, whose name stands at its head; null for one who has no row in the list. */
    public function keepOneOf(Request $request, ?object $customer, string $list): ?object
    {
        return $customer === null ? null : $this->keepThoseOf(request: $request, customers: collect([$customer]), list: $list)->first();
    }

    /** @return Collection<int, int> the ids; a guest counts in a series of their own, so the id of one names no customer */
    private function customersOf(string $list): Collection
    {
        return match ($list) {
            Order::class => Order::query()->where('is_guest', 0)->distinct()->pluck('customer_id'),
            OrderTransaction::class => OrderTransaction::query()->whereHas('order', static fn (Builder $orders): Builder => $orders->where('is_guest', 0))->distinct()->pluck('customer_id'),
            Review::class => Review::query()->withoutGlobalScope('active')->distinct()->pluck('customer_id'),
            default => $list::query()->distinct()->pluck('user_id'),
        };
    }
}
