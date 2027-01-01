<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Direct\CompanyClient;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderHttp;

/** Bosta is signed to with the key itself, without the word Bearer, which Bosta keeps for the tokens of a person's sign-in (docs.bosta.co, API keys). */
class BostaClient extends CompanyClient
{
    public function __construct(BostaAccounts $accounts, ProviderHttp $http)
    {
        parent::__construct($accounts, $http);
    }

    protected function signature(ProviderConfig $account): array
    {
        return ['Authorization' => $account->secret(BostaAccounts::API_KEY) ?? throw new ProviderUnavailableException(translate('direct_key_is_missing'))];
    }
}
