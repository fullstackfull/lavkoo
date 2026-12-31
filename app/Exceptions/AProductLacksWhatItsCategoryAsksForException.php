<?php

namespace App\Exceptions;

use App\Services\Catalog\WhatACategoryAsksOfAProduct;
use RuntimeException;

/** A product cannot be approved before it has the attributes its category asks for. The message is what the person at the desk reads. */
class AProductLacksWhatItsCategoryAsksForException extends RuntimeException
{
    /** @param array<int, string> $missing */
    public function __construct(array $missing)
    {
        parent::__construct(WhatACategoryAsksOfAProduct::inWords(missing: $missing));
    }
}
