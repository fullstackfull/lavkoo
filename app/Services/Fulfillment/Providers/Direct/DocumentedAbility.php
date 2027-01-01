<?php

namespace App\Services\Fulfillment\Providers\Direct;

/** One thing a company can or cannot be asked, by its own documentation: where that is written, in which version, on which day it was read, under what conditions. */
final readonly class DocumentedAbility
{
    /** Written down and built. */
    public const BUILT = 'built';
    /** Written down, built, and one part of it is said twice in two ways or not said: the first real answer shows it. */
    public const UNCLEAR = 'unclear';
    /** Written down and not built. */
    public const NOT_BUILT = 'not_built';
    /** Not written down. It stays closed, and the note says what is missing. */
    public const MISSING = 'missing';

    public function __construct(
        public string $key,
        public DirectService $service,
        public string $state,
        public string $page,
        public ?string $version,
        public string $readOn,
        public string $note = '',
    ) {
    }
}
