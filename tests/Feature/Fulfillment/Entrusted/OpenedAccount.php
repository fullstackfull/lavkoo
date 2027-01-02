<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;

/** An account as a test means it: one service of it. */
final readonly class OpenedAccount
{
    public function __construct(public string $provider, public int $id, public EntrustedService $service)
    {
    }
}
