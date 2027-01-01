<?php

/*
|--------------------------------------------------------------------------
| What a carrier's service needs to know of a place
|--------------------------------------------------------------------------
|
| Read only while the ability `address_coverage_in_four_answers` is on. `needs` is one of {@see \App\Enums\Address\CarrierPlaceNeed}: a place linked to the
| carrier's own list, the name of a city as the customer wrote it, or the country alone. A carrier that is not named here needs a linked place, because what
| nobody wrote down cannot be confirmed to a customer.
|
| `max_weight_grams` is the heaviest parcel the contract of this installation allows. Null means nobody wrote it down, and then no parcel is judged by it: a
| figure is entered out of the contract and never out of a guess.
|
| `holds_unlinked_places` says the carrier's own check before sending already holds a parcel whose city is not linked, under a reason its matching screen
| lists, so the parcel is left to that reason.
*/

return [
    'carriers' => [
        'torod_point' => ['needs' => 'linked_place', 'holds_unlinked_places' => true, 'max_weight_grams' => null],
        'm5azn' => ['needs' => 'written_city', 'holds_unlinked_places' => false, 'max_weight_grams' => null],
    ],
];
