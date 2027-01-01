<?php

namespace App\Services\Payments\Bnpl\Plans;

/** A provider whose contract with a merchant demands its general widget. It is then shown whatever the limits of a payment are, and the panel refuses to hide it. */
interface DemandsItsWidget
{
    /** Null where nothing is demanded in this market. */
    public function demandedIn(string $market): ?WidgetDemand;
}
