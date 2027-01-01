<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierOperation;
use App\Models\EntrustedGood;
use App\Models\EntrustedParcel;
use App\Models\EntrustedPickup;
use App\Models\EntrustedPlace;
use App\Models\EntrustedStock;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAnAccount;
use App\Services\Fulfillment\Providers\Bosta\BostaConnector;
use App\Services\Fulfillment\Providers\Bosta\BostaPickups;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Providers\Flextock\FlextockConnector;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** What Bosta or Flextock told of one account: its places, the goods it knows, what stands in its warehouse and when its courier comes. To show it asks nobody. */
final readonly class PageOfWhatACompanyKeeps
{
    public const STATES = [EntrustedGood::PROPOSED, EntrustedGood::AGREED, EntrustedGood::REFUSED];

    private const A_PAGE = 30;
    private const PICKUPS = 10;

    public function __construct(private EntrustedCompanies $companies, private BostaPickups $pickups)
    {
    }

    /** @return array<string, mixed> */
    public function of(StandingOfAnAccount $standing, string $show): array
    {
        $id = (int) $standing->account->id;
        $provider = $standing->account->provider;
        $keepsGoods = in_array(EntrustedService::Fulfilment, EntrustedCompanies::servicesOf($provider), true);
        $stock = EntrustedStock::query()->where('carrier_account_id', $id);
        $counts = EntrustedGood::query()->where('carrier_account_id', $id)->selectRaw('state, count(*) as many')->groupBy('state')->pluck('many', 'state');
        $goods = EntrustedGood::query()->where('carrier_account_id', $id)->where('state', $show)->orderBy('company_sku')->paginate(self::A_PAGE)->withQueryString();

        return [
            'places' => $this->places($id, $provider),
            'placesComeInAFile' => $provider === FlextockConnector::CODE,
            'keepsGoods' => $keepsGoods,
            'goodsWait' => $keepsGoods ? $this->whyNot($id, EntrustedService::Fulfilment, CarrierOperation::ReadCatalogue) : null,
            'stockWaits' => $keepsGoods ? $this->whyNot($id, EntrustedService::Fulfilment, CarrierOperation::ReadStock) : null,
            'makingWaits' => $keepsGoods ? $this->whyNot($id, EntrustedService::Fulfilment, CarrierOperation::WriteGoods) : null,
            'show' => $show,
            'counts' => $counts,
            'goods' => $goods,
            'names' => DB::table('products')->whereIn('id', $goods->pluck('product_id'))->pluck('name', 'id'),
            'stock' => (clone $stock)->whereIn('company_sku', $goods->pluck('company_sku'))->orderBy('warehouse_code')->get()->groupBy('company_sku'),
            'stockReadAt' => (clone $stock)->max('read_at'),
            'skusCounted' => (clone $stock)->distinct()->count('company_sku'),
            'courier' => $provider === BostaConnector::CODE ? $this->courier($id) : null,
        ];
    }

    /** Asks for the places the courier may come to and remembers their names for a day, for the list on the page. @return int how many there are */
    public function readPickupPlaces(int $accountId): int
    {
        $places = $this->pickups->locations($accountId);
        Cache::put(self::pickupPlacesOf($accountId), array_column($places, 'name', 'id'), now()->addDay());

        return count($places);
    }

    /** @return list<array{service: EntrustedService, listed: int, missing: int, at: ?string, waits: ?string}> */
    private function places(int $id, string $provider): array
    {
        return array_map(function (EntrustedService $service) use ($id): array {
            $known = EntrustedPlace::query()->where('carrier_account_id', $id)->where('service', $service->value);

            return [
                'service' => $service, 'listed' => (clone $known)->whereNull('missing_since')->count(), 'missing' => (clone $known)->whereNotNull('missing_since')->count(),
                'at' => $known->max('seen_at'), 'waits' => $this->whyNot($id, $service, CarrierOperation::ReadPlaces),
            ];
        }, EntrustedCompanies::servicesOf($provider));
    }

    /** @return array{names: array<string, string>, waiting: Collection<string, int>, visits: Collection<int, EntrustedPickup>, waits: ?string, placesWait: ?string, cancellingWaits: ?string} */
    private function courier(int $id): array
    {
        return [
            'names' => Cache::get(self::pickupPlacesOf($id), []),
            'waiting' => EntrustedParcel::query()->where('carrier_account_id', $id)->whereNotNull('leaves_from')->where('state', EntrustedParcel::MADE)->whereNotNull('remote_id')
                ->whereHas('fulfillment', static fn ($shipment) => $shipment->where('status', 'submitted'))->selectRaw('leaves_from, count(*) as many')->groupBy('leaves_from')->pluck('many', 'leaves_from'),
            'visits' => EntrustedPickup::query()->where('carrier_account_id', $id)->latest('id')->limit(self::PICKUPS)->get(),
            'waits' => $this->whyNot($id, EntrustedService::Shipping, CarrierOperation::AskPickup),
            'placesWait' => $this->whyNot($id, EntrustedService::Shipping, CarrierOperation::ReadPlaces),
            'cancellingWaits' => $this->whyNot($id, EntrustedService::Shipping, CarrierOperation::CancelPickup),
        ];
    }

    /** What keeps this operation shut for the service, or null where it may be asked for. */
    private function whyNot(int $id, EntrustedService $service, CarrierOperation $operation): ?string
    {
        try {
            $this->companies->opened($id, $service, $operation);
        } catch (EntrustedRefusal $refusal) {
            return $refusal->getMessage();
        }

        return null;
    }

    private static function pickupPlacesOf(int $accountId): string
    {
        return 'places_the_courier_comes_to_' . $accountId;
    }
}
