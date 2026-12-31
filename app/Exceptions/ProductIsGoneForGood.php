<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\GoneHttpException;

/** A product that was deleted: its address had a page and will have none again, which a search engine is told in so many words. */
class ProductIsGoneForGood extends GoneHttpException
{
    public function __construct(public readonly ?int $categoryId)
    {
        parent::__construct();
    }
}
