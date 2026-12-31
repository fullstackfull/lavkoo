<?php

// The operations of the engine's concurrency tests (tests/Feature/Odoo/Engine/TwoAtOnceTest.php).

use Tests\Support\Concurrency\OdooEngineOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('odoo_engine.tell', [OdooEngineOperations::class, 'tell']);
