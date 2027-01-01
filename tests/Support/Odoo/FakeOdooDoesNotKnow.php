<?php

namespace Tests\Support\Odoo;

use LogicException;

/**
 * The real Odoo has this and the simulator does not work it out. It is said aloud, because a made-up answer would let a test pass that the real server fails.
 * Ask the lab to add it, after it was seen on the real server.
 */
final class FakeOdooDoesNotKnow extends LogicException
{
}
