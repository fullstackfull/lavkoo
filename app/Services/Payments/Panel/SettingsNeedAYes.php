<?php

namespace App\Services\Payments\Panel;

use RuntimeException;

/** What is published is not what was looked at, or takes the last way to pay away and nobody said that this is meant. Nothing was published. */
final class SettingsNeedAYes extends RuntimeException
{
    /** @param list<array{market: string, channel: string}> $withoutAWay */
    public function __construct(public readonly array $withoutAWay = [])
    {
        parent::__construct('The payment settings were not confirmed as they stand.');
    }
}
