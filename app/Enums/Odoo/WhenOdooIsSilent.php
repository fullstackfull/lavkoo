<?php

namespace App\Enums\Odoo;

/** What a customer who wants to pay is told while Odoo does not answer. Units shared by several shops are only sold blindly as far as the margin leaves some over. */
enum WhenOdooIsSilent: string
{
    case Refuse = 'refuse';
    case SellDownToMargin = 'sell_to_margin';
}
