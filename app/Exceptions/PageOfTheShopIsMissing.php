<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Nothing lives at this address of the shop. It keeps the word that was asked for, so that the page can offer what comes near it. */
class PageOfTheShopIsMissing extends NotFoundHttpException
{
    public function __construct(public readonly string $word)
    {
        parent::__construct();
    }
}
