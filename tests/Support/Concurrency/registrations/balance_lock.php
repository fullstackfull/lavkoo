<?php

// The operation of tests/Feature/Concurrency/BalanceLockDeadlockConcurrencyTest.php, registered in every worker process.

use Tests\Support\Concurrency\BalanceLockOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('balance_lock.credit_two_wallets', [BalanceLockOperations::class, 'creditTwoWalletsInOneTransaction']);
