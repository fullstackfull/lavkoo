<?php

// The order-edit half of the restock race (tests/Feature/Concurrency/RestockBudgetConcurrencyTest.php), registered in
// every worker process. A worker loads only these registration files, so an operation declared anywhere else would
// simply not exist in it.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\OrderEditRestockOperations;

Operations::register('returns.edit_order_lines', [OrderEditRestockOperations::class, 'editOrderLines']);
