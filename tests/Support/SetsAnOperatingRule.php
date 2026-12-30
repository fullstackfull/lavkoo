<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Saves a setting of the operator the way the panel leaves it, and makes the few plain tables what reads it looks into. */
trait SetsAnOperatingRule
{
    protected function operatingRule(string $key, mixed $value): void
    {
        if (!Schema::hasTable('business_settings')) {
            Schema::create('business_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('type');
                $table->longText('value')->nullable();
                $table->timestamps();
            });
        }
        DB::table('business_settings')->updateOrInsert(['type' => $key], ['value' => is_array($value) ? json_encode($value) : (is_bool($value) ? (int) $value : $value)]);
        Cache::flush();
    }

    /** @param string $columns the names of the columns, apart by a space; what each holds is told from its name */
    protected function plainTable(string $name, string $columns): void
    {
        Schema::dropIfExists($name);
        Schema::create($name, function (Blueprint $table) use ($columns): void {
            foreach (explode(' ', $columns) as $column) {
                match (true) {
                    $column === 'id' => $table->id(),
                    str_ends_with($column, '_at') || str_ends_with($column, '_until') => $table->timestamp($column)->nullable(),
                    in_array($column, ['visitor_id', 'entity_id'], true) => $table->string($column, 191)->nullable(),
                    preg_match('/(_id|count|attempts|failures|qty|quantity|stock|units)$/', $column) === 1 => $table->bigInteger($column)->nullable(),
                    preg_match('/(price|amount|rate|cost|rating|balance)$/', $column) === 1 => $table->decimal($column, 24, 4)->nullable(),
                    preg_match('/^(details|payload|metadata|action_params|before|after|images|live_values|test_values)$/', $column) === 1 => $table->longText($column)->nullable(),
                    default => $table->string($column, 191)->nullable(),
                };
            }
        });
    }
}
