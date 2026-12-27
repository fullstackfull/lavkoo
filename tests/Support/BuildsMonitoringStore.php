<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The tables Monitoring keeps its figures in, as they stand on a host that has them. No migration of this repository makes them. */
trait BuildsMonitoringStore
{
    private function buildMonitoringStore(): void
    {
        config(['monitoring.connection' => null]);
        foreach ($this->monitoringStructure() as $name => $table) {
            Schema::dropIfExists($name);
            Schema::create($name, static function (Blueprint $blueprint) use ($name, $table): void {
                foreach ($table['columns'] as $column => $type) {
                    [$kind, $default] = array_pad(explode('=', $type, 2), 2, null);
                    $definition = match (rtrim($kind, '?')) {
                        'id' => $blueprint->id($column),
                        'integer' => $blueprint->bigInteger($column),
                        'double' => $blueprint->double($column),
                        'moment' => $blueprint->dateTime($column),
                        'text' => $blueprint->string($column, 1000),
                    };
                    str_ends_with($kind, '?') && $definition->nullable();
                    $default !== null && $definition->default($default);
                }
                foreach ($table['unique'] as $number => $columns) {
                    $blueprint->unique($columns, $name . '_u' . $number);
                }
            });
        }
    }

    private function dropMonitoringStore(): void
    {
        foreach (array_keys($this->monitoringStructure()) as $name) {
            Schema::dropIfExists($name);
        }
    }

    /** @return array<string, array{columns: array<string, string>, unique: list<list<string>>}> */
    private function monitoringStructure(): array
    {
        return json_decode(file_get_contents(base_path('tests/Fixtures/monitoring-store-structure.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
