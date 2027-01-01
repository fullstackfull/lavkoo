<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Models\PaymentSettlementProfile;
use App\Services\Payments\Settlements\SettlementSwitches;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class TheTablesAreAddedAndTakenBackTest extends SettlementTestCase
{
    private const TABLES = [
        'payment_settlement_profiles', 'payment_settlement_tariffs', 'payment_settlement_items', 'payment_settlement_ties', 'payment_settlement_shares', 'payment_settlement_differences',
    ];

    private function migration(): Migration
    {
        return require database_path('migrations/2027_08_07_100000_create_the_settlements_of_payment_accounts.php');
    }

    private function there(): array
    {
        return array_values(array_filter(self::TABLES, Schema::hasTable(...)));
    }

    public function test_they_are_added_twice_without_harm_and_taken_back_while_they_are_empty(): void
    {
        $this->migration()->up();
        $this->assertSame(self::TABLES, $this->there());
        $this->migration()->down();
        $this->assertSame([], $this->there());
        $this->migration()->down();
        $this->migration()->up();
        $this->assertSame(self::TABLES, $this->there());
    }

    public function test_a_table_that_holds_something_is_not_dropped_and_neither_is_any_other(): void
    {
        $this->profile($this->account());

        try {
            $this->migration()->down();
            $this->fail('What is written nowhere else was forgotten.');
        } catch (RuntimeException) {
            $this->assertSame(self::TABLES, $this->there());
            $this->assertSame(1, PaymentSettlementProfile::query()->count());
        }
    }

    public function test_the_lender_is_added_twice_without_harm_and_not_forgotten_once_it_is_said(): void
    {
        $lender = require database_path('migrations/2027_08_07_100100_tell_the_lender_and_its_share_in_a_settlement.php');
        $lender->down();
        $this->assertFalse(Schema::hasColumn('payment_settlement_tariffs', 'programme') || Schema::hasColumn('payment_settlement_items', 'expected_share'));
        $this->assertFalse(app(SettlementSwitches::class)->areKept(), 'With the code here before its migration nothing is written.');
        $lender->up();
        $lender->up();
        $this->profile($this->account(), charges: [['programme' => 'valu'] + $this->fixed('3')]);

        $this->expectException(RuntimeException::class);
        $lender->down();
    }
}
