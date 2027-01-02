<?php

namespace App\Enums\Geography;

/** What a carrier's service can do with a place. A place that is found is not yet a place that is served. */
enum PlaceService: string
{
    case Served = 'served';
    case NotServed = 'not_served';
    case NeedsLink = 'needs_link';
    case Unknown = 'unknown';
}
