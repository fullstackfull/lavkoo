<?php

namespace App\Services\Fulfillment\Providers\Direct;

use BackedEnum;

/** One question a company is asked, by its own name. Whether it reads or writes is said in `ExternalOperations`, and never taken from the method. */
interface CompanyOperation extends BackedEnum
{
    public function method(): string;

    /** The address below the root of its service; a word in braces is replaced by what it is asked about. */
    public function path(): string;

    /** The switch it waits for; null for what a person's own "check the connection" asks, and for what became of a parcel that has left. */
    public function switch(): ?DirectSwitch;

    /** How often the company lets one address of the internet ask this in a minute, where it says so. */
    public function mostInAMinute(): ?int;
}
