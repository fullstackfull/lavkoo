<?php

namespace App\Enums\Geography;

/** Whether a place is offered. Only an active one is; the others still open by their number. */
enum PlaceStatus: string
{
    case Active = 'active';
    case Historic = 'historic';
    case Merged = 'merged';
    case Held = 'held';
}
