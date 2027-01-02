<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\EntrustedParcel;
use App\Models\Order;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Providers\Flextock\FlextockConnector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What the page of parcels booked on the company's own page shows: an order with what of it still has no parcel, and orders whose code nobody wrote yet. To show it asks nobody. */
final readonly class PageOfWhatWasBookedThere
{
    private const MOST = 30;

    public function __construct(private EntrustedCompanies $companies, private UnitsOfAnOrder $units)
    {
    }

    /** @return array<string, mixed> */
    public function of(StandingOfAnAccount $standing, ?int $orderId): array
    {
        $order = $orderId === null ? null : $this->orderOf($standing, $orderId);
        $services = $this->servicesWithTheirLock($standing);

        return [
            'asked' => $orderId, 'order' => $order,
            'left' => $order === null ? new Collection() : $this->units->linesOf($order)->filter(static fn (object $line): bool => $line->left > 0),
            'followable' => array_keys(array_filter($services, static fn (?string $lock): bool => $lock === null)), 'locks' => array_unique(array_filter($services)),
            'withoutCode' => $standing->account->provider === FlextockConnector::CODE ? $this->withoutCode((int) $standing->account->id) : new Collection(),
        ];
    }

    /** An order of the shop this account serves; another shop's order is as if it were not there. An account of no shop in particular is opened by nobody who is restricted to some. */
    public function orderOf(StandingOfAnAccount $standing, int $orderId): ?Order
    {
        $market = MarketOfAnAccount::of($standing);

        return Order::query()->whereKey($orderId)->when($market !== null, static fn (Builder $orders): Builder => $orders->where('storefront_country', $market))->first();
    }

    /** @return array<string, string|null> by service, what keeps its parcels from being followed */
    private function servicesWithTheirLock(StandingOfAnAccount $standing): array
    {
        $locks = [];
        foreach (EntrustedCompanies::servicesOf($standing->account->provider) as $service) {
            $locks[$service->value] = $this->lockOf((int) $standing->account->id, $service);
        }

        return $locks;
    }

    private function lockOf(int $account, EntrustedService $service): ?string
    {
        try {
            $this->companies->opened($account, $service, CarrierOperation::Track);
        } catch (EntrustedRefusal $refusal) {
            return $refusal->getMessage();
        }

        return null;
    }

    /** @return Collection<int, EntrustedParcel> */
    private function withoutCode(int $account): Collection
    {
        return EntrustedParcel::query()->with('fulfillment')->where('carrier_account_id', $account)->where('state', EntrustedParcel::MADE)->whereNull('remote_code')
            ->whereHas('fulfillment', static fn ($shipment) => $shipment->whereNotIn('status', [FulfillmentStatus::Cancelled->value, FulfillmentStatus::Returned->value]))
            ->latest('id')->limit(self::MOST)->get();
    }
}
