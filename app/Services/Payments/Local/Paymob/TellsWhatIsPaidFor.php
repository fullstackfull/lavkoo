<?php

namespace App\Services\Payments\Local\Paymob;

use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;

/** The contracts of the engine carry no customer and no lines, and Paymob requires both, so the connector asks for them here. */
interface TellsWhatIsPaidFor
{
    /** The purchase, or in one word why there is none that may be shown to Paymob. */
    public function of(Attempt $attempt, ExactAmount $amount): PaymobPurchase|string;
}
