<?php

namespace App\Services\Odoo\Taxes\Sources;

use App\Services\Odoo\Taxes\TaxPolicies;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** The day a sale is taxed on, in the time of its country, by the event the company chose. Not chosen, or not happened yet, is null. */
class TaxDays
{
    public function __construct(private readonly TaxPolicies $policies)
    {
    }

    public function of(int $legalEntityId, string $country, ?CarbonInterface $placedAt, ?CarbonInterface $deliveredAt): ?string
    {
        $moment = match ($this->policies->dayOf($legalEntityId)) {
            TaxPolicies::PLACED => $placedAt,
            TaxPolicies::DELIVERED => $deliveredAt,
            default => null,
        };

        return $this->inTheTimeOf(country: $country, moment: $moment);
    }

    public function inTheTimeOf(string $country, ?CarbonInterface $moment): ?string
    {
        $zone = config("gcc.storefronts.countries.{$country}.timezone") ?: date_default_timezone_get();

        return $moment === null ? null : Carbon::parse($moment)->setTimezone($zone)->toDateString();
    }
}
