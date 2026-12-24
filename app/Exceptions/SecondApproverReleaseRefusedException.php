<?php

namespace App\Exceptions;

use RuntimeException;

/** A setting that asks for a second person and that the server does not switch off as asked. The message says why, in words the operator can act on. */
class SecondApproverReleaseRefusedException extends RuntimeException
{
}
