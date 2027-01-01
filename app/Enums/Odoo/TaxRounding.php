<?php

namespace App\Enums\Odoo;

enum TaxRounding: string
{
    case Line = 'line';
    case Document = 'document';
}
