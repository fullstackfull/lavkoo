<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Providers\Direct\CompanyAnswer;
use App\Services\Fulfillment\Providers\Direct\DirectAccounts;
use App\Services\Fulfillment\Providers\Direct\DirectAdapter;
use App\Services\Fulfillment\Providers\Direct\DirectService;
use App\Services\Fulfillment\Support\ProviderConfig;

class BostaAdapter extends DirectAdapter
{
    protected function book(): DirectAccounts
    {
        return app(BostaAccounts::class);
    }

    protected function ask(ProviderConfig $account): CompanyAnswer
    {
        return app(BostaClient::class)->ask(
            $account->account(),
            DirectAccounts::serviceOf($account) === DirectService::Shipping ? BostaOperation::Locations : BostaOperation::Products,
            ['page' => 1, 'limit' => 1],
        );
    }
}
