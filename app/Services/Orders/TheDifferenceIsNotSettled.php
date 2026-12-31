<?php

namespace App\Services\Orders;

use RuntimeException;

/** Why a shop could not settle what an edit of its order left open. Nothing of it is recorded, and the message is for the person who asked. */
final class TheDifferenceIsNotSettled extends RuntimeException
{
}
