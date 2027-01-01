<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Direct\CompanyClient;
use App\Services\Fulfillment\Providers\Direct\DirectCompanies;
use App\Services\Fulfillment\Providers\Direct\DirectService;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\ProviderHttp;

/** Bosta is signed to with the key itself, without the word Bearer, which Bosta keeps for the tokens of a person's sign-in (docs.bosta.co, API keys). */
class BostaClient extends CompanyClient
{
    public function __construct(DirectCompanies $companies, ProviderHttp $http)
    {
        parent::__construct($companies, $http);
    }

    /** Shipping and fulfilment are two systems: a key of one is a stranger to the other. */
    public static function keysOf(DirectService $service): array
    {
        return [$service->value . '_key'];
    }

    protected function signature(ProviderConfig $account): array
    {
        return ['Authorization' => $account->secret(self::keysOf(DirectCompanies::serviceOf($account))[0]) ?? throw new ProviderUnavailableException(translate('direct_key_is_missing'))];
    }
}
