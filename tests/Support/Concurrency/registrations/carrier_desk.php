<?php

// What two do at once at a carrier's desk (tests/Feature/Concurrency/TwoAtOnceAtACarriersDeskTest.php), registered in every worker process.

use Tests\Support\Concurrency\CarrierDeskOperations;
use Tests\Support\Concurrency\Operations;

foreach (['promise', 'tell', 'send', 'readMoney'] as $operation) {
    Operations::register("carrier_desk.{$operation}", [CarrierDeskOperations::class, $operation]);
}
