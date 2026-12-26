<?php

namespace App\Services\Delivery;

/** What became of a code a rider entered. */
enum DeliveryCodeAnswer
{
    case Right;
    case Wrong;
    case TooManyWrongCodes;
}
