<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\ProviderConfig;

/** One call to OTO in the name of one account. The sign-in, the switches above every write and the record of the call belong to whoever implements it. */
interface AsksOto
{
    /** @param array<string, mixed> $with the query of a GET, the body of a POST */
    public function ask(ProviderConfig $account, string $operation, string $method, string $path, array $with = []): HttpResult;
}
