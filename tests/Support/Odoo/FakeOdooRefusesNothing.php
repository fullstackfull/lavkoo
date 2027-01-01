<?php

namespace Tests\Support\Odoo;

use RuntimeException;

/** XML-RPC cannot say "nothing". A method that answers nothing did its work, and the caller is told of a fault. */
final class FakeOdooRefusesNothing extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('cannot marshal None unless allow_none is enabled');
    }
}
