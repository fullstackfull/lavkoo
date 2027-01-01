<?php

namespace App\Enums\Odoo;

/** Who issues the official invoice of a market. One of them does, and the others only keep its number. */
enum InvoiceIssuer: string
{
    /** The shop prints its own numbered invoice; the one in Odoo carries that number as its reference. */
    case Shop = 'shop';
    case Odoo = 'odoo';
    /** A marketplace or a public platform issues it. Its paper is tied, and none is made. */
    case Outside = 'outside';

    public function makesOneInOdoo(): bool
    {
        return $this !== self::Outside;
    }
}
