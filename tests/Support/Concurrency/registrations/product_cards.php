<?php

// The operations of tests/Feature/Concurrency/PeopleJoinOneProductAtOnceTest.php.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\ProductCardOperations;

Operations::register('product_cards.join', [ProductCardOperations::class, 'join']);
Operations::register('product_cards.ask', [ProductCardOperations::class, 'ask']);
