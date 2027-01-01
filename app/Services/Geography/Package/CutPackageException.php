<?php

namespace App\Services\Geography\Package;

use RuntimeException;

/** A file ended early or holds something else than its manifest says. Nothing of it is published. */
final class CutPackageException extends RuntimeException
{
}
