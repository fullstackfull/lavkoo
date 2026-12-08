<?php

// The operation of the delivered-credit concurrency test
// (tests/Feature/Concurrency/DeliveredCreditConcurrencyTest.php), registered in every worker process.

use Tests\Support\Concurrency\DeliveredOrderOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('delivered_order.deliver_and_pay_courier', [DeliveredOrderOperations::class, 'deliverAndPayTheCourier']);
