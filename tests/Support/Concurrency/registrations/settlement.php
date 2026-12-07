<?php

// The operation of the settlement concurrency test
// (tests/Feature/Concurrency/SettlementConcurrencyTest.php), registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\SettlementOperations;

Operations::register('settlement.settle_a_delivery', [SettlementOperations::class, 'settleADelivery']);
