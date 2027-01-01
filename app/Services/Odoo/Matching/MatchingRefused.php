<?php

namespace App\Services\Odoo\Matching;

use RuntimeException;

/** Something was asked of the matching centre that it will not do. The message is for the person who asked, in their own words. */
class MatchingRefused extends RuntimeException
{
}
