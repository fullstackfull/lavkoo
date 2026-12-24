<?php

// The operation of the auction commission concurrency test (tests/Feature/Concurrency/AuctionCommissionConcurrencyTest.php), registered in
// every worker process.

use Tests\Support\Concurrency\AuctionCommissionOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('auction.hand_over_commission', [AuctionCommissionOperations::class, 'handOver']);
