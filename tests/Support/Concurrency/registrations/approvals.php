<?php

// The operation of the approval concurrency test (tests/Feature/Concurrency/AnApprovalCountsOnceConcurrencyTest.php), registered in every
// worker process.

use Tests\Support\Concurrency\ApprovalOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('approvals.send_a_form', [ApprovalOperations::class, 'sendAForm']);
