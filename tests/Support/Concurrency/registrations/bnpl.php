<?php

// The operations of the buy-now-pay-later race tests (tests/Feature/Concurrency/BnplOperationsRaceTest.php, BnplReleaseRaceTest.php,
// BnplStartRaceTest.php), registered in every worker process.

use Tests\Support\Concurrency\BnplOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('bnpl.ask', [BnplOperations::class, 'ask']);
Operations::register('bnpl.deliver', [BnplOperations::class, 'deliver']);
Operations::register('bnpl.open', [BnplOperations::class, 'open']);
Operations::register('bnpl.pay_meanwhile', [BnplOperations::class, 'payMeanwhile']);
