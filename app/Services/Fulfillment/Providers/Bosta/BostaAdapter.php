<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Providers\Entrusted\CompanyAnswer;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedAdapter;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Support\ProviderConfig;

class BostaAdapter extends EntrustedAdapter
{
    protected static function company(): string
    {
        return BostaConnector::CODE;
    }

    protected function ask(ProviderConfig $account): CompanyAnswer
    {
        return app(BostaClient::class)->ask(
            $account,
            EntrustedCompanies::serviceOf($account) === EntrustedService::Shipping ? BostaOperation::Locations : BostaOperation::Products,
            ['page' => 1, 'limit' => 1],
        );
    }
}
