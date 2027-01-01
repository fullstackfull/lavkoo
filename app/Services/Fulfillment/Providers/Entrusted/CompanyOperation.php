<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use BackedEnum;

/** One question a company is asked, by its own name. Whether it reads or writes is said in `ExternalOperations`, and never taken from the method. */
interface CompanyOperation extends BackedEnum
{
    public function method(): string;

    /** The address below the root of its service; a word in braces is replaced by what it is asked about. */
    public function path(): string;

    /** What has to be open for the account and service; null for what several of them ask, where the door judges by the name of the request. */
    public function operation(): ?CarrierOperation;

    /** How often the company lets one address of the internet ask this in a minute, where it says so. */
    public function mostInAMinute(): ?int;
}
