<?php

namespace Tests\Feature\Fulfillment\Direct;

use App\Services\Fulfillment\Providers\Direct\DirectService;

/** An account as a test means it: one service of it. */
final readonly class OpenedAccount
{
    public function __construct(public string $provider, public int $id, public DirectService $service)
    {
    }
}
