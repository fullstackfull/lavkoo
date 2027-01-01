<?php

namespace App\Enums\Fulfillment;

/** An account belongs for good to the company's trial world or to its real one. */
enum CarrierEnvironment: string
{
    case Test = 'test';
    case Live = 'live';

    public function labelKey(): string
    {
        return 'carrier_environment_' . $this->value;
    }
}
