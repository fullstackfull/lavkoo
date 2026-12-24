<?php

// The operations of tests/Feature/Concurrency/TheBooksOfAnEditedSaleRaceTest.php, registered in every worker process.

use Tests\Support\Concurrency\Operations;
use Tests\Support\Concurrency\SaleBooksOperations;

Operations::register('sale_books.edit', [SaleBooksOperations::class, 'edit']);
Operations::register('sale_books.ask_again', [SaleBooksOperations::class, 'askAgain']);
Operations::register('sale_books.refund', [SaleBooksOperations::class, 'refund']);
