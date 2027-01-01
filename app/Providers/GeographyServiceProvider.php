<?php

namespace App\Providers;

use App\Services\Geography\Contracts\DescribesCountries;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Directory\CountryForms;
use App\Services\Geography\Directory\PlaceFinder;
use App\Services\Geography\Directory\PlaceUses;
use App\Services\Geography\Directory\UsesByOldAddresses;
use Illuminate\Support\ServiceProvider;

/** The shop's own directory of places. It asks nobody outside, and nothing reads it until a part of the shop that is switched on does. */
class GeographyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FindsPlaces::class, PlaceFinder::class);
        $this->app->bind(DescribesCountries::class, CountryForms::class);
        $this->app->tag([UsesByOldAddresses::class], PlaceUses::TAG);
    }
}
