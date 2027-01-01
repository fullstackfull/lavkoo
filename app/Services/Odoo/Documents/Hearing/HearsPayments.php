<?php

namespace App\Services\Odoo\Documents\Hearing;

use App\Enums\Odoo\OdooDomain;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Documents\Payments\PaymentSteps;

class HearsPayments extends HearsADocument
{
    public function domain(): OdooDomain
    {
        return OdooDomain::Payments;
    }

    public function model(): string
    {
        return PaymentSteps::MODEL;
    }

    public function fields(OdooScope $scope): array
    {
        return PaymentSteps::FIELDS;
    }
}
