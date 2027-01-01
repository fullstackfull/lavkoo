<?php

namespace Tests\Support\Odoo;

use RuntimeException;

/** The line went dead before an answer came. Whether anything was done is known to the server alone. */
final class FakeOdooLostAnswer extends RuntimeException
{
}
