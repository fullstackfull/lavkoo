<?php

namespace App\Providers;

use App\Http\Controllers\Admin\Geography\PlacesDirectoryController;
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
        // The address form and the carriers write numbers of the standing lists, so those go on answering them until both read the directory by its own numbers.
        $this->app->when([PlacesDirectoryController::class])->needs(FindsPlaces::class)->give(PlaceFinder::class);
        $this->app->bind(DescribesCountries::class, CountryForms::class);
        $this->app->tag([UsesByOldAddresses::class], PlaceUses::TAG);
    }
}
