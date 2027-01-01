<?php

// The operations of tests/Feature/DirectSupply/SeveralAtOnceTest.php.

use Tests\Support\Concurrency\DirectSupplyOperations;
use Tests\Support\Concurrency\Operations;

foreach (['prepare', 'divide', 'approve', 'spend', 'deliver'] as $operation) {
    Operations::register('direct_supply.' . $operation, [DirectSupplyOperations::class, $operation]);
}
