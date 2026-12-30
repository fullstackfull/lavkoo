<?php

namespace App\Services\Settings;

use App\Models\BusinessSetting;
use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Cache\Events\KeyForgetFailed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The settings of the shop as one request holds them.
 *
 * One amount asks for four settings, and each question brought the whole table back out of the cache: a sheet of a thousand orders read it some
 * hundred thousand times. They are read once and put away by what puts the cache away. Bound for one request or one queued job, never longer;
 * and a command that runs for hours reads them again every few seconds, because another process may have changed them and no event says so here.
 */
final class SettingsInHand
{
    private const SECONDS_IN_HAND = 5;

    /** @var Collection<int, BusinessSetting>|null */
    private ?Collection $settings = null;

    /** @var array<string, BusinessSetting> */
    private array $byName = [];

    private float $readAt = 0.0;

    /** @return Collection<int, BusinessSetting> */
    public function all(): Collection
    {
        if ($this->settings === null || microtime(true) - $this->readAt > self::SECONDS_IN_HAND) {
            $this->settings = Cache::remember(CACHE_BUSINESS_SETTINGS_TABLE, CACHE_FOR_3_HOURS, static fn (): Collection => BusinessSetting::all());
            $this->byName = [];
            foreach ($this->settings as $setting) {
                $this->byName[$setting['type']] ??= $setting;
            }
            $this->readAt = microtime(true);
        }

        return $this->settings;
    }

    /** Whether they can be read without asking the database. */
    public function areThere(): bool
    {
        return $this->settings !== null || Cache::has(CACHE_BUSINESS_SETTINGS_TABLE);
    }

    public function named(string $name): ?BusinessSetting
    {
        $this->all();

        return $this->byName[$name] ?? null;
    }

    public function putAwayWith(KeyWritten|KeyForgotten|KeyForgetFailed|CacheFlushed $event): void
    {
        if ($event instanceof CacheFlushed || $event->key === CACHE_BUSINESS_SETTINGS_TABLE) {
            $this->settings = null;
        }
    }
}
