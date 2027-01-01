<?php

namespace App\Services\Fulfillment\Centre;

use App\Models\CarrierParcel;
use App\Models\EntrustedParcel;
use App\Services\Fulfillment\Providers\Bosta\BostaDelivery;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedPlanner;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use Illuminate\Validation\Rule;

/** What a person may tell a company of one parcel before it is booked: only what the service of its account takes, and nothing where it takes nothing. */
final readonly class WishesOfAParcel
{
    private const RULES = [
        EntrustedPlanner::MAY_BE_OPENED => ['nullable', 'boolean'],
        EntrustedPlanner::NOTE => ['nullable', 'string', 'max:255'],
        EntrustedPlanner::OWN_COURIER => ['required', 'string', 'max:60'],
        EntrustedPlanner::OWN_WAYBILL => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9]+$/'],
    ];

    public function __construct(private EntrustedCompanies $companies)
    {
    }

    /** @return array<string, mixed> what was said so far, by the names of what may be said; empty once the company may have the parcel */
    public function of(CarrierParcel $parcel): array
    {
        $theirs = in_array($parcel->provider, EntrustedCompanies::codes(), true) && $parcel->mayStillChange() ? EntrustedParcel::ofShipment($parcel->provider_fulfillment_id) : null;

        return $theirs === null ? [] : $theirs->only($this->takenBy(provider: $parcel->provider, account: $theirs->carrier_account_id, service: $theirs->service->value));
    }

    /** @return list<string> */
    public function takenBy(string $provider, ?int $account, ?string $service): array
    {
        if ($account === null || !in_array($provider, EntrustedCompanies::codes(), true)) {
            return [];
        }
        $services = EntrustedCompanies::servicesOf($provider);
        $meant = EntrustedService::tryFrom((string) $service) ?? (count($services) === 1 ? $services[0] : null);
        $config = $meant === null ? null : $this->companies->account($account, $meant);

        return $config === null ? [] : $this->companies->desk($config)->wishesOf($config);
    }

    /** @param list<string> $taken @return array<string, list<mixed>> */
    public static function rules(array $taken): array
    {
        return array_intersect_key(self::RULES + [EntrustedPlanner::SIZE => ['nullable', Rule::in(BostaDelivery::SIZES)]], array_flip($taken));
    }
}
