<?php

namespace App\Exceptions;

use RuntimeException;

/** The change was decided, taken back or written anew after this person opened it. */
class TheChangeWasNotTheOneSeenException extends RuntimeException
{
}
