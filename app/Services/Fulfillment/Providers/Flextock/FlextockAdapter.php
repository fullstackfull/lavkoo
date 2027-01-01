<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Services\Fulfillment\Providers\Entrusted\CompanyAnswer;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedAdapter;
use App\Services\Fulfillment\Support\ProviderConfig;

class FlextockAdapter extends EntrustedAdapter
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
