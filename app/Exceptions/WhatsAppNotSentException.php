<?php

namespace App\Exceptions;

use RuntimeException;

/** Why the shop did not write to a customer on WhatsApp, in words of its own that whoever pressed the button may read. What a provider answered is not among them. */
class WhatsAppNotSentException extends RuntimeException
{
}
