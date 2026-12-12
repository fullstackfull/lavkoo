<?php

// The operation of the abandoned-cart reminder death tests (tests/Feature/Concurrency/AReminderIsNotRepeatedAfterARunThatDiedTest.php),
// registered in every worker process. A worker loads only these registration files, so an operation declared anywhere else
// would simply not exist in it.

use Tests\Support\Concurrency\AbandonedCartOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('abandoned_cart.remind_and_die', [AbandonedCartOperations::class, 'remindAndDie']);
