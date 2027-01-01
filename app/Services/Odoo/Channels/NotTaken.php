<?php

namespace App\Services\Odoo\Channels;

use RuntimeException;

/** A person asked for something that would count an amount twice, mix two companies or guess. The message is for them. */
final class NotTaken extends RuntimeException
{
}
