<?php

namespace App\Services\Geography\Matching;

use App\Services\Settings\TablesOfTheShop;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Schema;

/** Whether the shop works with the lists of its carriers by scope. Off, which is how every shop comes, nothing here reads, writes, asks or shows anything. */
#[Singleton]
final class CarrierPlacesSwitch
{
    public const SETTING = 'carrier_places_status';

    private bool $foundWide = false;

    private bool $foundFiles = false;

    public function __construct(private readonly TablesOfTheShop $tables)
    {
    }

    public function isOn(): bool
    {
        return (bool) getWebConfig(name: self::SETTING) && $this->isReady();
    }

    public function isReady(): bool
    {
        return $this->tables->has('carrier_place_scopes') && $this->listsAreWidened() && ($this->foundFiles = $this->foundFiles || Schema::hasColumn('carrier_place_scopes', 'looked_at'));
    }

    /** Have the lists that stood before been given their new columns? Until then they are read and written as they were. */
    public function listsAreWidened(): bool
    {
        return $this->foundWide = $this->foundWide || (Schema::hasColumn('provider_cities', 'our_place_id') && Schema::hasColumn('provider_city_mappings', 'held_reason'));
    }
}
