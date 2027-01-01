<?php

namespace App\Enums\Odoo;

/** Who keeps a balance or does a stage. One answer for each, and until somebody gave it nothing of it is opened. */
enum KeptBy: string
{
    case Undecided = 'undecided';
    case Shop = 'shop';
    case Odoo = 'odoo';
}
