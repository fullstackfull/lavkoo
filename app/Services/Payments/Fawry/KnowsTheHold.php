<?php

namespace App\Services\Payments\Fawry;

use App\Services\Payments\Engine\Data\Attempt;
use Carbon\CarbonImmutable;

/** An attempt handed to a connector does not say until when its goods are kept, and a number that can be paid after that sells what is not there. */
interface KnowsTheHold
{
    /** Null where nothing is held for it. */
    public function until(Attempt $attempt): ?CarbonImmutable;
}
