<?php

// The operations of the races of the payments engine (tests/Feature/PaymentEngine/Engine/TwoAtOnceTest.php), registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\PaymentEngineOperations;

Operations::register('payment_engine.start', [PaymentEngineOperations::class, 'start']);
Operations::register('payment_engine.start_shown', [PaymentEngineOperations::class, 'startWithACode']);
Operations::register('payment_engine.paid', [PaymentEngineOperations::class, 'hearThatItWasPaid']);
Operations::register('payment_engine.agree', [PaymentEngineOperations::class, 'agreeAboutMoneyPutAside']);
Operations::register('payment_engine.give_back', [PaymentEngineOperations::class, 'giveBack']);
Operations::register('payment_engine.publish', [PaymentEngineOperations::class, 'publish']);
Operations::register('payment_engine.press', [PaymentEngineOperations::class, 'press']);
