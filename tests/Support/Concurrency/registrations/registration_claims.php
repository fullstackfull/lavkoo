<?php

// The operation of the registration-claim concurrency test (tests/Feature/Concurrency/ADifferentGuestEachIsNotADeadlockTest.php),
// registered in every worker process. A worker loads only these registration files, so an operation declared anywhere else would
// simply not exist in it.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\RegistrationClaimOperations;

Operations::register('registration.register_a_guest', [RegistrationClaimOperations::class, 'registerAGuest']);
