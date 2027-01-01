<?php

namespace App\Services\Odoo\Documents\Hearing;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Invoicing\InvoiceSteps;

class HearsInvoices extends HearsADocument
{
    public function domain(): OdooDomain
    {
        return OdooDomain::Invoicing;
    }

    public function model(): string
    {
        return InvoiceSteps::MODEL;
    }

    public function fields(OdooScope $scope): array
    {
        return InvoiceSteps::FIELDS;
    }
}
