<?php

// The operations of the refund concurrency tests (tests/Feature/Concurrency/RefundConcurrencyTest.php), registered in every
// worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\RefundOperations;

Operations::register('refunds.mark_refunded', [RefundOperations::class, 'markRefunded']);
Operations::register('refunds.return_amount_to_wallet', [RefundOperations::class, 'returnAmountToWallet']);
Operations::register('refunds.change_order_status', [RefundOperations::class, 'changeOrderStatus']);
Operations::register('refunds.cancel_while_the_desk_arrives', [RefundOperations::class, 'cancelWhileTheDeskArrives']);
Operations::register('refunds.look_as_the_desk_after_a_cancellation', [RefundOperations::class, 'lookAsTheDeskAfterACancellation']);
Operations::register('refunds.refund_as_the_desk_while_a_cancellation_arrives', [RefundOperations::class, 'refundAsTheDeskWhileACancellationArrives']);
Operations::register('refunds.cancel_after_the_desk_took_the_order', [RefundOperations::class, 'cancelAfterTheDeskTookTheOrder']);
