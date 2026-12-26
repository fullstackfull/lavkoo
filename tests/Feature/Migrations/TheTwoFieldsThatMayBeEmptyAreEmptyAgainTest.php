<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A sale at a panel's till without an address and a withdrawal without a note are both written with an empty field, on a database built by the migrations of today too. */
class TheTwoFieldsThatMayBeEmptyAreEmptyAgainTest extends TestCase
{
    private const FIELDS = ['orders' => 'billing_address_data', 'withdraw_requests' => 'transaction_note'];

    public function test_both_fields_may_be_empty_what_is_written_stays_and_a_second_run_changes_nothing(): void
    {
        foreach (self::FIELDS as $table => $field) {
            Schema::dropIfExists($table);
            Schema::create($table, function (Blueprint $blueprint) use ($field) {
                $blueprint->id();
                $blueprint->text($field);
            });
            DB::table($table)->insert(['id' => 1, $field => 'written before']);
        }

        $this->runTheMigration();
        foreach (self::FIELDS as $table => $field) {
            DB::table($table)->insert(['id' => 2, $field => null]);
            $this->assertSame([1 => 'written before', 2 => null], DB::table($table)->orderBy('id')->pluck($field, 'id')->all());
        }

        DB::enableQueryLog();
        $this->runTheMigration();
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => preg_match('/^\s*(alter|create|drop|insert|update)/i', $query) === 1));
    }

    private function runTheMigration(): void
    {
        (require base_path('database/migrations/2027_03_27_100000_let_two_empty_fields_be_empty_again.php'))->up();
    }
}
