<?php

namespace App\Services\Fulfillment\Providers\Flextock;

use App\Services\Fulfillment\Providers\Direct\DirectAccounts;
use App\Services\Fulfillment\Providers\Direct\DirectService;

/** The accounts held at Flextock, whose external interface is that of its warehouse. */
class FlextockAccounts extends DirectAccounts
{
    public const CODE = 'flextock';
    public const USERNAME = 'username';
    public const PASSWORD = 'password';
    public const KEY = 'key';
    public const ACCESS_TOKEN = 'access_token';
    public const REFRESH_TOKEN = 'refresh_token';

    public static function code(): string
    {
        return self::CODE;
    }

    public function services(): array
    {
        return [DirectService::Fulfilment];
    }

    public function secretsOf(DirectService $service): array
    {
        return [self::USERNAME, self::PASSWORD, self::KEY];
    }

    protected function issued(): array
    {
        return [self::ACCESS_TOKEN, self::REFRESH_TOKEN];
    }
}
