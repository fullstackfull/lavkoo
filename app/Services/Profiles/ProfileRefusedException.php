<?php

namespace App\Services\Profiles;

use RuntimeException;

/** What was asked of a profile cannot be; the message says why, in the language of who asked. */
class ProfileRefusedException extends RuntimeException
{
}
