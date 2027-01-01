<?php

namespace Tests\Feature\Fulfillment;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Every table these parts bring can be asked for twice and is gone again when its migration goes back. */
final class TheTablesOfTheCarriersAreAddedAndTakenBackTest extends TestCase
{
    /** @return array<string, array{string, list<string>}> */
    public static function parts(): array
    {
        return [
            'what a carrier lists' => ['2027_09_02_100000_keep_what_a_carrier_lists.php', [
                'carrier_place_scopes', 'carrier_place_arrivals', 'carrier_place_questions', 'carrier_place_names',
            ]],
            'the accounts of OTO' => ['2027_09_04_100000_create_the_accounts_of_oto.php', ['oto_accounts', 'oto_account_bindings']],
            'the parcels of OTO' => ['2027_09_04_100100_create_the_parcels_of_oto.php', [
                'oto_places', 'oto_pickup_places', 'oto_parcels', 'oto_parcel_units', 'oto_quotes', 'oto_choice_rules', 'oto_goods_kinds', 'oto_goods_limits',
                'oto_notifications', 'oto_returns', 'oto_return_units',
            ]],
            'the places and goods of a carrier' => ['2027_09_05_100000_create_carrier_places_and_goods_tables.php', [
                'carrier_desks', 'carrier_places', 'carrier_place_owners', 'carrier_listed_goods', 'carrier_goods', 'packing_units', 'carrier_boxes',
                'carrier_stock_readings', 'carrier_stock_writes', 'carrier_goods_sent', 'carrier_goods_sent_lines',
            ]],
            'the money of a carrier' => ['2027_09_05_100100_create_carrier_money_tables.php', ['carrier_money_lines', 'carrier_cash_movements']],
            'the parcels entrusted to a carrier' => ['2027_09_12_100000_create_what_entrusted_parcels_need.php', [
                'entrusted_parcels', 'entrusted_parcel_units', 'entrusted_errands', 'entrusted_errand_units', 'entrusted_goods', 'entrusted_stock',
                'entrusted_places', 'entrusted_notices', 'entrusted_pickups', 'entrusted_money_lines',
            ]],
            'the goods a supplier sends' => ['2027_07_05_100000_create_goods_sent_by_the_supplier.php', [
                'supply_agreements', 'supply_sources', 'direct_orders', 'direct_order_lines', 'direct_deliveries', 'supplier_bills', 'supplier_bill_shares',
                'supplier_money', 'supplier_money_uses', 'supplier_claims', 'direct_collections', 'direct_supply_closed_books',
            ]],
        ];
    }

    /** @param list<string> $tables */
    #[DataProvider('parts')]
    public function test_they_are_added_twice_without_harm_and_taken_back(string $file, array $tables): void
    {
        $migration = require database_path('migrations/' . $file);
        $this->assertInstanceOf(Migration::class, $migration);
        $migration->down();
        $this->assertSame([], $this->there(tables: $tables));

        $migration->up();
        $migration->up();
        $this->assertSame($tables, $this->there(tables: $tables));

        $migration->down();
        $this->assertSame([], $this->there(tables: $tables));
    }

    /**
     * @param list<string> $tables
     * @return list<string>
     */
    private function there(array $tables): array
    {
        return array_values(array_filter($tables, Schema::hasTable(...)));
    }
}
