<?php

// The operation of the platform alert push concurrency test
// (tests/Feature/Concurrency/PlatformAlertPushConcurrencyTest.php), registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\PlatformAlertPushOperations;

Operations::register('platform_admin.push_alerts', [PlatformAlertPushOperations::class, 'run']);
