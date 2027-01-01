<?php

namespace App\Services\Payments\Settlements\Enums;

/** Whether the card was given out in the country of the merchant. Only some providers say it, and only after the payment. */
enum Origin: string
{
    case Local = 'local';
    case Foreign = 'foreign';

    public function inWords(): string
    {
        return translate('card_' . $this->value);
    }
}
