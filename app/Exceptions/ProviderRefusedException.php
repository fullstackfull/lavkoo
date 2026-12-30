<?php

namespace App\Exceptions;

use RuntimeException;

/** Google, Facebook or Apple does not vouch for the person an app wants to sign in, or not for this shop. The message is for the log and never for the person. */
class ProviderRefusedException extends RuntimeException
{
}
