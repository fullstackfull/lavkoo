<?php

namespace App\Services\Fulfillment\Providers\Bosta;

use App\Services\Fulfillment\Providers\Direct\DirectAccounts;
use App\Services\Fulfillment\Providers\Direct\DirectService;

/** The accounts held at Bosta. Shipping and fulfilment are two systems there, and a key of one says nothing to the other. */
class BostaAccounts extends DirectAccounts
{
    public const CODE = 'bosta';
    public const API_KEY = 'api_key';

    public static function code(): string
    {
        return self::CODE;
    }

    public function services(): array
    {
        return [DirectService::Shipping, DirectService::Fulfilment];
    }

    public function secretsOf(DirectService $service): array
    {
        return [self::API_KEY];
    }
}
