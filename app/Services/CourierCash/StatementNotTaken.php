<?php

namespace App\Services\CourierCash;

use RuntimeException;

/** A sheet, or a sum written by hand, that was not taken, with the sentence its reader gets. */
final class StatementNotTaken extends RuntimeException
{
}
