<?php

namespace App\Enums\Odoo;

/** What is kept in step with Odoo. Each has a direction, an owner and a switch of its own in every scope; opening one opens no other. */
enum OdooDomain: string
{
    case Catalogue = 'catalogue';
    case Prices = 'prices';
    case Partners = 'partners';
    case Stock = 'stock';
    case Sales = 'sales';
    case Fulfilment = 'fulfilment';
    case Purchasing = 'purchasing';
    case Dropship = 'dropship';
    case Invoicing = 'invoicing';
    case Payments = 'payments';
    case Returns = 'returns';
    case Commissions = 'commissions';
    case Settlements = 'settlements';
    case Expenses = 'expenses';
    case Taxes = 'taxes';
}
