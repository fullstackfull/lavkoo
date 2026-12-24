<?php

namespace App\Services\SalesChannels\Attention;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Dispatch\DispatchGate;
use App\Services\SalesChannels\Dispatch\OrderPlacedAfterTheStop;
use App\Services\SalesChannels\Support\ChannelAccountMarketStop;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The marketplace orders that wait for a person because their buyer ordered after our market had stopped ({@see OrderPlacedAfterTheStop}).
 *
 * Only orders of an account the application ships for: where the provider makes the shipments itself, or no dispatch switch is on, nothing here
 * would have been shipped by us, so nothing is held. An order that something else stands in the way of as well is listed all the same, because
 * whether it goes on or is cancelled at the marketplace is a person's to decide either way.
 *
 * Letting an order through is allowed to whoever may dispatch it, so an employee of some countries is shown, and may release, the orders of
 * the accounts that sell there and of no other.
 */
final class OrdersHeldAfterAStop implements AttentionRule
{
    public function __construct(
        private readonly OrderPlacedAfterTheStop $afterTheStop,
        private readonly DispatchGate $gate,
        private readonly ChannelAccountMarketStop $marketStop,
        private readonly StaffCountryScope $staff,
    ) {
    }

    public function isInForce(): bool
    {
        return OrderPlacedAfterTheStop::isInForce();
    }

    public function narrow(Builder $rows): Builder
    {
        $markets = $this->staff->countriesOf(admin: auth('admin')->user());

        $accounts = SalesChannelAccount::query()->get()->filter(fn (SalesChannelAccount $account): bool => $this->gate->shipsFor($account)
            && ($markets === null || in_array($this->marketStop->marketOf($account), $markets, true)));

        return $this->afterTheStop->narrow(orders: $rows, accounts: $accounts)->with('account');
    }

    public function factsOf(Model $row): array
    {
        return $this->afterTheStop->factsOf($row);
    }
}
