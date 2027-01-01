<?php

namespace App\Enums\Address;

/** What the part "Address" can do beyond what stood before. Each is a business setting of its own and is off until a person switches it on. */
enum AddressAbility: string
{
    /** The form that starts with the country and asks for the levels the country has, and the API under it. */
    case PlacesForm = 'address_places_form';

    /** A pair of countries may be opened towards a country that has no shop here. */
    case DeliveryOutsideMarkets = 'address_delivery_outside_markets';

    /** A customer who cannot find their area may propose it. */
    case MissingPlaces = 'address_missing_places';

    /** What a carrier can do with a place is told in four answers, and what is not confirmed is not charged. */
    case CoverageInFourAnswers = 'address_coverage_in_four_answers';
}
