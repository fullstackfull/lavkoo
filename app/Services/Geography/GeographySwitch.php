<?php

namespace App\Services\Geography;

use App\Services\Geography\Directory\DirectorySchema;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Container\Attributes\Singleton;

/** Whether the shop works with its directory of places in the panel. Off, which is how every shop comes, no page is there, nothing is fetched and nothing is written. */
#[Singleton]
final class GeographySwitch
{
    public const SETTING = 'geography_directory_status';

    public function __construct(private readonly TablesOfTheShop $tables)
    {
    }

    public function isOn(): bool
    {
        return (bool) getWebConfig(name: self::SETTING) && $this->isReady();
    }

    public function isReady(): bool
    {
        return DirectorySchema::isThere() && $this->tables->has('geo_works');
    }

    /** Looks for a newer release once a month; a switch of its own, worth nothing without the first. */
    public function looksForNewReleases(): bool
    {
        return (bool) getWebConfig(name: (string) config('geography.refresh_setting')) && $this->isOn();
    }
}
