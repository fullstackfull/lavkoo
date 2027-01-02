<?php

namespace App\Services\Odoo\Contracts;

use App\Services\Odoo\Data\ShopEvent;

/** Keeps an event in the transaction of the change itself. It calls nobody, and does nothing at all while no scope wants the event. */
interface ShopOutbox
{
    public function record(ShopEvent $event): void;
}
