<?php

// The operations of tests/Feature/PaymentEngine/Settlements/TwoAtOnceCountAPaymentOnceTest.php, registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\SettlementOfPaymentsOperations;

Operations::register('settlement_of_payments.look', [SettlementOfPaymentsOperations::class, 'look']);
Operations::register('settlement_of_payments.take', [SettlementOfPaymentsOperations::class, 'take']);
Operations::register('settlement_of_payments.agree', [SettlementOfPaymentsOperations::class, 'agree']);
