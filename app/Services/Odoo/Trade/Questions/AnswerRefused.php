<?php

namespace App\Services\Odoo\Trade\Questions;

use RuntimeException;

/** An answer that cannot be carried out, by the name of its reason. Nothing was written. */
final class AnswerRefused extends RuntimeException
{
}
