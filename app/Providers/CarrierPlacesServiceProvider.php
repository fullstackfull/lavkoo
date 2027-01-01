<?php

namespace App\Providers;

use App\Services\Geography\Carriers\TorodPlaces;
use App\Services\Geography\Contracts\FindsPlaces;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Matching\CarrierLists;
use App\Services\Geography\Matching\PlacesForCarriers;
use App\Services\Geography\PlacesOfTheAddressBook;
use Illuminate\Support\ServiceProvider;

/** The places of the carriers. A carrier with a list of its own adds its adapter to the tag from its own provider. */
class CarrierPlacesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([TorodPlaces::class], CarrierLists::TAG);
        $this->app->bind(ResolvesPlacesForCarriers::class, PlacesForCarriers::class);
        $this->app->bindIf(FindsPlaces::class, PlacesOfTheAddressBook::class);
    }
}
