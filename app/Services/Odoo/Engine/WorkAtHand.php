<?php

namespace App\Services\Odoo\Engine;

/** The event a run is telling at this moment, so that each write is kept under it. */
class WorkAtHand
{
    public ?int $eventId = null;
}
