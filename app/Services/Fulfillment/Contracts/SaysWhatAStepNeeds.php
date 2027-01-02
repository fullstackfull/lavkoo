<?php

namespace App\Services\Fulfillment\Contracts;

use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\NotDone;

/** An adapter that knows before it asks whether its company can be asked for a step of this very parcel, so that nothing is written down that could not be. */
interface SaysWhatAStepNeeds
{
    /** @return list<string> the reasons the company takes, of which one has to be named; empty where it asks for none */
    public function reasonsFor(ProviderFulfillment $parcel, StepOfAParcel $kind): array;

    /** Judged from what is kept here: nothing is sent. @throws NotDone */
    public function mustBeAbleToTake(ProviderFulfillment $parcel, StepOfAParcel $kind): void;
}
