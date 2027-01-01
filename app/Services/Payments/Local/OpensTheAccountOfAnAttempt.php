<?php

namespace App\Services\Payments\Local;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;

/** The account an attempt was started through, with its credentials open. The engine answers this; while nothing is bound to it, the page of the code is not there. */
interface OpensTheAccountOfAnAttempt
{
    public function of(Attempt $attempt): ?AccountInUse;
}
