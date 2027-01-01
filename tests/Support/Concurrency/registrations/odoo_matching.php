<?php

// The operations of the matching centre's concurrency tests (tests/Feature/Odoo/Matching/TwoAtOnceTest.php).

use Tests\Support\Concurrency\OdooMatchingOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('odoo_matching.compare', [OdooMatchingOperations::class, 'compare']);
Operations::register('odoo_matching.answer', [OdooMatchingOperations::class, 'answer']);
