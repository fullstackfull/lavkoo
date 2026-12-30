<?php

// The operations of the paid-callback concurrency test (tests/Feature/Concurrency/PaidCallbackConcurrencyTest.php) and of the record of what a
// payment covered (tests/Feature/Concurrency/WhatAPaymentCoveredIsRecordedOnceTest.php) and of two payments for one basket
// (tests/Feature/Concurrency/TwoPaymentsForOneBasketConcurrencyTest.php), registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\PaidSettlementOperations;

Operations::register('paid_settlement.settle', [PaidSettlementOperations::class, 'settle']);
Operations::register('paid_settlement.claim_and_write_late', [PaidSettlementOperations::class, 'claimAndWriteLate']);
Operations::register('paid_settlement.register_and_settle', [PaidSettlementOperations::class, 'registerAndSettle']);
Operations::register('paid_settlement.settle_a_due', [PaidSettlementOperations::class, 'settleADue']);
Operations::register('paid_settlement.take_a_refund', [PaidSettlementOperations::class, 'takeARefundOutOfThePayments']);
Operations::register('paid_settlement.settle_a_kept_basket', [PaidSettlementOperations::class, 'settleAKeptBasket']);
Operations::register('paid_settlement.conclude_a_return', [PaidSettlementOperations::class, 'concludeAReturn']);
