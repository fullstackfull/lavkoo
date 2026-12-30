<?php

namespace App\Services\Monitoring\Checks;

use App\Services\Monitoring\InstallationReading;

/** Red while the shop runs on a key everybody has, in another mode than live, or with error pages that show its inside. Names the point, never a value. */
class InstallationCheck implements Check
{
    public function __construct(private readonly InstallationReading $installation)
    {
    }

    public function key(): string
    {
        return 'installation';
    }

    public function kind(): string
    {
        return 'health';
    }

    public function run(): CheckResult
    {
        $dangers = array_column($this->installation->dangers(), 'key');

        return $dangers === []
            ? CheckResult::ok($this->key(), 'The shop has keys of its own, runs live and keeps its errors to itself.')
            : CheckResult::failing($this->key(), 'Not in order: ' . str_replace('_', ' ', implode(', ', $dangers)) . '. The security page of the monitoring says what is the matter.');
    }
}
