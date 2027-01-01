<?php

namespace App\Services\Fulfillment\Contracts;

use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelStep;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\DeskAnswer;

/** An adapter of a company that can be asked for something after the booking. What it does not name is done on the company's own page and written down by hand. */
interface TakesStepsOfAParcel
{
    /** @return list<StepOfAParcel> */
    public function stepsItTakes(): array;

    /** Asked once for each step. The reference of the step goes with it where the company takes one; an answer that is not certain is `unknown`. */
    public function take(ProviderFulfillment $parcel, CarrierParcelStep $step): DeskAnswer;
}
