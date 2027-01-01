<?php

namespace App\Services\Payments\Settlements;

use RuntimeException;

/** Refused, with a reason a person can read. */
final class NotSettled extends RuntimeException
{
}
