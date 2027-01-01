<?php

namespace App\Services\Geography\Sources;

use RuntimeException;

/** Fewer bytes arrived than the server had said. */
final class CutDownloadException extends RuntimeException
{
}
