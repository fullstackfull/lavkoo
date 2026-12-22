<?php

// The operations of the platform admin acts concurrency test
// (tests/Feature/Concurrency/PlatformAdminActsConcurrencyTest.php), registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\PlatformAdminActOperations;

Operations::register('platform_admin.act', [PlatformAdminActOperations::class, 'act']);
Operations::register('platform_admin.move_the_issue_from_outside', [PlatformAdminActOperations::class, 'moveTheIssueFromOutside']);
