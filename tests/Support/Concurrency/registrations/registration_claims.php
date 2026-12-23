<?php

// The operations of the registration-claim concurrency tests (tests/Feature/Concurrency/ADifferentGuestEachIsNotADeadlockTest.php and
// TwoAccountsForOneIdentityAtOnceTest.php),
// registered in every worker process. A worker loads only these registration files, so an operation declared anywhere else would
// simply not exist in it.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\RegistrationClaimOperations;

Operations::register('registration.register_a_guest', [RegistrationClaimOperations::class, 'registerAGuest']);
Operations::register('registration.open_an_account', [RegistrationClaimOperations::class, 'openAnAccount']);
Operations::register('registration.take_a_number', [RegistrationClaimOperations::class, 'takeANumber']);
