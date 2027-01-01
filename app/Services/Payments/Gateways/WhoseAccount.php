<?php

namespace App\Services\Payments\Gateways;

/** What is said of a payment that no company account can be opened for ({@see AccountOfThePayment}). */
enum WhoseAccount
{
    /** It was started on the settings of the shop and stays on them. */
    case TheShops;

    /** It was started through an account that cannot be used now: nothing is sent, settled or failed. */
    case NobodysToUse;
}
