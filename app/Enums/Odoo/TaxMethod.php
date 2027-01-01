<?php

namespace App\Enums\Odoo;

enum TaxMethod: string
{
    case Percent = 'percent';
    /** An amount for each piece, in the currency the rule names. */
    case Fixed = 'fixed';
    case None = 'none';
}
