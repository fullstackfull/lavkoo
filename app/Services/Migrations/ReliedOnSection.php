<?php

namespace App\Services\Migrations;

use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityCheck;
use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityOptions;
use App\Services\Fulfillment\Readiness\Compatibility\CompatibilitySection;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyProbe;

/**
 * Whether a copy has what this programme's pending migrations rely on (`m:860`).
 *
 * The one comparison both commands make: `gcc:migrations:rehearse` stops on it before its first statement, and `fulfillment:compatibility`
 * reports it as a warning beside its own findings, because the integration it judges does not need every one of them.
 */
final class ReliedOnSection implements CompatibilitySection
{
    private const SECTION = 'migrations';

    public function __construct(private readonly ProgrammeMigrations $migrations)
    {
    }

    public function checks(ReadOnlyProbe $probe, CompatibilityOptions $options): array
    {
        return $this->checksReporting($probe, CompatibilityCheck::FAIL);
    }

    /** @return list<CompatibilityCheck> */
    public function checksReporting(ReadOnlyProbe $probe, string $aDifferenceIs): array
    {
        $ran = $probe->migrationsRan();

        if ($ran === null) {
            return [new CompatibilityCheck(
                section: self::SECTION,
                name: 'what the pending migrations rely on',
                status: $aDifferenceIs,
                detail: 'the database has no migrations table, so it is not a restored copy of the platform. Nothing may be migrated on it: restore the copy first.',
            )];
        }

        $pending = $this->migrations->pending($ran);
        $missing = $this->migrations->missingFrom(pending: $pending, columnsOf: static fn (string $table): array => array_keys($probe->columns($table)));

        return [new CompatibilityCheck(
            section: self::SECTION,
            name: 'what the pending migrations rely on',
            status: $missing === [] ? CompatibilityCheck::PASS : $aDifferenceIs,
            detail: $missing === []
                ? count($pending) . ' migration(s) of this programme are pending and everything they rely on is there'
                : count($missing) . ' thing(s) the pending migrations rely on are not there, so some of them would do nothing and look like a success: ' . implode('; ', $missing),
            facts: ['pending' => $pending, 'missing' => $missing],
        )];
    }
}
