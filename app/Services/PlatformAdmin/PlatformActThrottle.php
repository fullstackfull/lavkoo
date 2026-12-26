<?php

namespace App\Services\PlatformAdmin;

use Illuminate\Cache\RateLimiter;

/**
 * How many acts of daily management one admin may make in an hour (F-036, F-037), whichever acts they are.
 *
 * Counted per ADMIN, as the exports are ({@see PlatformExportThrottle}), and in the limiter's own store. One number for all of them: a phone that was
 * left open is stopped by what it does and not by which button does it.
 */
final class PlatformActThrottle
{
    private const SECONDS_PER_HOUR = 3600;

    public function __construct(private readonly PlatformAdminSettings $settings, private readonly RateLimiter $limiter)
    {
    }

    public function exceeded(int $adminId): bool
    {
        return $this->limiter->tooManyAttempts(key: $this->key(adminId: $adminId), maxAttempts: $this->settings->actsPerHour());
    }

    public function hit(int $adminId): void
    {
        $this->limiter->hit(key: $this->key(adminId: $adminId), decaySeconds: self::SECONDS_PER_HOUR);
    }

    public function secondsUntilAvailable(int $adminId): int
    {
        return max(1, $this->limiter->availableIn(key: $this->key(adminId: $adminId)));
    }

    private function key(int $adminId): string
    {
        return "platform-admin:act:{$adminId}";
    }
}
