<?php

namespace App\Services\PlatformAdmin;

/**
 * What one run of {@see PlatformAlertPushes} came to: how many alerts of the severities the owner named stand, how many of them the phones were told of
 * now, how many the push service would not take, and whether there is a push service at all.
 *
 * `heldBack` are the ones nobody was told of because a phone that may not hear them could not be taken off their topic, and `phonesNotMoved` how many
 * phones the push service would not move: both are for the next run.
 */
final readonly class PlatformAlertPushRun
{
    public function __construct(
        public int $standing,
        public int $told,
        public int $refused,
        public bool $reachesPhones,
        public int $heldBack = 0,
        public int $phonesNotMoved = 0,
    ) {
    }

    /** Whether everything this run had to do is done, and nothing of it is left to the next one. */
    public function isComplete(): bool
    {
        return $this->refused === 0 && $this->heldBack === 0 && $this->phonesNotMoved === 0;
    }
}
