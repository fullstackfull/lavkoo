<?php

// The operation of tests/Feature/Concurrency/TwoWhoOrderTheSameGoodsTest.php, registered in every worker process.

use Tests\Support\Concurrency\BuyingOperations;
use Tests\Support\Concurrency\Operations;

Operations::register('buying.draft', [BuyingOperations::class, 'draft']);
