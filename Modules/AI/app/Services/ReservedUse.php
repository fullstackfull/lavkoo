<?php

namespace Modules\AI\app\Services;

/** One text that was counted before it was asked for, and what is needed to give it back. */
final readonly class ReservedUse
{
    public function __construct(
        public string $kind,
        public int $id,
        public string $month,
        public bool $withPicture,
        public string $section,
    ) {
    }
}
