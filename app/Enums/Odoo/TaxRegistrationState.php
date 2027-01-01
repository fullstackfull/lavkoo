<?php

namespace App\Enums\Odoo;

enum TaxRegistrationState: string
{
    case Registered = 'registered';
    case NotRegistered = 'not_registered';
    case BeingChecked = 'being_checked';
}
