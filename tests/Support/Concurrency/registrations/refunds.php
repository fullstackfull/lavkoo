<?php

// The operations of the refund concurrency tests (tests/Feature/Concurrency/RefundConcurrencyTest.php), registered in every
// worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\RefundOperations;

Operations::register('refunds.mark_refunded', [RefundOperations::class, 'markRefunded']);
Operations::register('refunds.return_amount_to_wallet', [RefundOperations::class, 'returnAmountToWallet']);
Operations::register('refunds.change_order_status', [RefundOperations::class, 'changeOrderStatus']);
Operations::register('refunds.cancel_while_another_arrives', [RefundOperations::class, 'cancelWhileAnotherArrives']);
Operations::register('refunds.mark_refunded_after_a_cancellation', [RefundOperations::class, 'markRefundedAfterACancellation']);
Operations::register('refunds.confirm_after_a_cancellation', [RefundOperations::class, 'confirmAfterACancellation']);
Operations::register('refunds.mark_refunded_while_a_cancellation_arrives', [RefundOperations::class, 'markRefundedWhileACancellationArrives']);
Operations::register('refunds.cancel_after_the_desk_took_the_order', [RefundOperations::class, 'cancelAfterTheDeskTookTheOrder']);
