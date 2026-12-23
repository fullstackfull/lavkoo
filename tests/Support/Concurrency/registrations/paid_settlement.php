<?php

// The operations of the paid-callback concurrency test (tests/Feature/Concurrency/PaidCallbackConcurrencyTest.php) and of the record of what a
// payment covered (tests/Feature/Concurrency/WhatAPaymentCoveredIsRecordedOnceTest.php), registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\PaidSettlementOperations;

Operations::register('paid_settlement.settle', [PaidSettlementOperations::class, 'settle']);
Operations::register('paid_settlement.claim_and_write_late', [PaidSettlementOperations::class, 'claimAndWriteLate']);
Operations::register('paid_settlement.register_and_settle', [PaidSettlementOperations::class, 'registerAndSettle']);
Operations::register('paid_settlement.settle_a_due', [PaidSettlementOperations::class, 'settleADue']);
Operations::register('paid_settlement.take_a_refund', [PaidSettlementOperations::class, 'takeARefundOutOfThePayments']);
