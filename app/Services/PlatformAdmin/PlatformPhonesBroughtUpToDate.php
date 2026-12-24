<?php

namespace App\Services\PlatformAdmin;

/**
 * What came of bringing the phones to what their operators may hear, before a run tells anything ({@see PlatformAdminDevices::bringUpToDate()}).
 */
final readonly class PlatformPhonesBroughtUpToDate
{
    /**
     * @param int $notMoved how many phones the push service would not move; the next run tries them again
     * @param list<string> $closedTopics the topics one of those phones may still be on and may not hear: whatever is sent there would reach it
     */
    public function __construct(public int $notMoved, public array $closedTopics)
    {
    }
}
