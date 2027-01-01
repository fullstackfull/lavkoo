<?php

namespace App\Enums\Bnpl;

/** When the company that lends says yes or no to the customer. Until then a plan is an offer and no approval. */
enum LenderDecides: string
{
    case WHILE_PAYING = 'while_paying';
    case AFTER_THE_ORDER = 'after_the_order';
}
