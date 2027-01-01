<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Services\Fulfillment\Support\HttpResult;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Str;

/** Stands where the connection to OTO will: nothing leaves this host, and every question is answered with that. */
class OtoIsNotConnected implements AsksOto
{
    public function ask(ProviderConfig $account, string $operation, string $method, string $path, array $with = []): HttpResult
    {
        return new HttpResult(kind: HttpResult::NOT_SENT, status: null, json: null, body: '', error: 'OTO is not connected.', durationMs: 0, correlationId: (string) Str::uuid());
    }
}
