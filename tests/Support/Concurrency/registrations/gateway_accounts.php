<?php

// The operation of the gateway account concurrency test (tests/Feature/Concurrency/OneGatewayAccountIsInUseConcurrencyTest.php), registered in every
// worker process.

use Tests\Support\Concurrency\GatewayAccountOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('gateway_accounts.change', [GatewayAccountOperations::class, 'change']);
