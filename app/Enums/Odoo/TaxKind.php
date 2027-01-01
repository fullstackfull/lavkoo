<?php

namespace App\Enums\Odoo;

/** The kinds of tax a line can meet. Each is decided by itself. */
enum TaxKind: string
{
    /** Value added tax, sales tax or a spending fee: what the customer sees as "the tax". */
    case Consumption = 'consumption';
    case Customs = 'customs';
    case Excise = 'excise';
    case Withholding = 'withholding';
}
