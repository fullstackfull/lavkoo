<?php

namespace App\Services\Payments\Settlements\Enums;

/** How a charge is counted. */
enum ChargedHow: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
    case PercentAndFixed = 'percent_and_fixed';
    case Steps = 'steps';

    public function inWords(): string
    {
        return translate('charged_how_' . $this->value);
    }
}
