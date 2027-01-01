<?php

// The operations of the races of Paymob, Paymera and MTN Cash (tests/Feature/Concurrency/LocalGatewaysConcurrencyTest.php), registered in every worker
// process.

use Tests\Support\Concurrency\LocalGatewayOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('local_gateways.press', [LocalGatewayOperations::class, 'press']);
Operations::register('local_gateways.hear', [LocalGatewayOperations::class, 'hear']);
Operations::register('local_gateways.press_mtn', [LocalGatewayOperations::class, 'pressMtn']);
Operations::register('local_gateways.press_old_mtn', [LocalGatewayOperations::class, 'pressTheOldMtn']);
