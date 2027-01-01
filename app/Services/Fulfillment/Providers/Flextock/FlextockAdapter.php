<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Services\Fulfillment\Providers\Direct\CompanyAnswer;
use App\Services\Fulfillment\Providers\Direct\DirectAdapter;
use App\Services\Fulfillment\Support\ProviderConfig;

class FlextockAdapter extends DirectAdapter
{
    protected static function company(): string
    {
        return FlextockConnector::CODE;
    }

    protected function ask(ProviderConfig $account): CompanyAnswer
    {
        return app(FlextockClient::class)->signIn($account);
    }
}
