<?php

// The operations of the two-payouts-at-once test (tests/Feature/Concurrency/TwoPayoutsOfOneShopAtOnceTest.php), registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\SellerPayoutOperations;

Operations::register('seller_payout.request', [SellerPayoutOperations::class, 'request']);
Operations::register('seller_payout.settle', [SellerPayoutOperations::class, 'settle']);
