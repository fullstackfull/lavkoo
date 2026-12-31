<?php

namespace App\Services\Catalog\Works;

use App\Models\ProductWork;
use App\Models\ProductWorkLine;

/** What one kind of work does to one product. It runs inside the transaction of its line, so a line is done whole or not at all. */
interface KindOfWork
{
    /** @return array{ok: bool, reason?: string, change?: array<string, mixed>, product_id?: int} */
    public function do(ProductWork $work, ProductWorkLine $line): array;

    /** @return array{ok: bool, reason?: string} */
    public function takeBack(ProductWork $work, ProductWorkLine $line): array;
}
