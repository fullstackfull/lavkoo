<?php

namespace App\Services\Monitoring\Checks;

use App\Services\Address\MapLookup;

/** Tells the administration that the address search is about to go empty, while it still answers. The questions are counted where they are asked; this only reads. */
class MapQuestionsCheck implements Check
{
    public function __construct(private readonly MapLookup $map)
    {
    }

    public function key(): string
    {
        return 'maps';
    }

    public function kind(): string
    {
        return 'health';
    }

    public function run(): CheckResult
    {
        $near = $this->map->addressNearItsFigure();
        if ($near !== null) {
            return CheckResult::degraded(
                $this->key(),
                "One network address ({$near['network']}) used {$near['asked']} of its {$near['figure']} map questions. Over that, nobody behind it finds an address. Raise the figure, or name your proxy in TRUSTED_PROXIES.",
                context: $near,
            );
        }

        $today = $this->map->askedToday();

        return $this->map->isUnusual(asked: $today)
            ? CheckResult::degraded($this->key(), "The shop has asked the map {$today} questions today, more than the figure it wants to be told of. Each is paid for with its key.", context: ['asked' => $today])
            : CheckResult::ok($this->key(), "{$today} map questions today.", context: ['asked' => $today]);
    }
}
