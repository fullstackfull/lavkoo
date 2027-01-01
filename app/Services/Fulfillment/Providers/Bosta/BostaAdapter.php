<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Providers\Direct\CompanyAnswer;
use App\Services\Fulfillment\Providers\Direct\DirectAdapter;
use App\Services\Fulfillment\Providers\Direct\DirectCompanies;
use App\Services\Fulfillment\Providers\Direct\DirectService;
use App\Services\Fulfillment\Support\ProviderConfig;

class BostaAdapter extends DirectAdapter
{
    protected static function company(): string
    {
        return BostaConnector::CODE;
    }

    protected function ask(ProviderConfig $account): CompanyAnswer
    {
        return app(BostaClient::class)->ask(
            $account,
            DirectCompanies::serviceOf($account) === DirectService::Shipping ? BostaOperation::Locations : BostaOperation::Products,
            ['page' => 1, 'limit' => 1],
        );
    }
}
