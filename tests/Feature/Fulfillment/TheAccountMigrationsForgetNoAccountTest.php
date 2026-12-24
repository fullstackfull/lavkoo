<?php

namespace Tests\Feature\Fulfillment;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The two migrations that let a shipment name the account it was sent under and keep the lists of two accounts apart (m:930).
 *
 * A rollback that forgot which company a record belongs to would leave one company's parcels and stock to the other, so each is refused while
 * there is such a record and only then: an installation whose carriers have one account can take both back and lose nothing.
 */
class TheAccountMigrationsForgetNoAccountTest extends CourierShipmentsTestCase
{
    private const SHIPMENTS = '2027_02_22_100000_record_the_account_a_shipment_is_sent_under';

    private const LISTS = '2027_02_22_100100_keep_each_accounts_lists_apart';

    private const OF_KUWAIT = ['fulfillment_account_id' => 4, 'fulfillment_account_country' => 'KW'];

    /** A record of a country's own account in every table the two gave one to: the migration, the column that says whose it is, the row. */
    private const RECORDS = [
        'provider_fulfillments' => [self::SHIPMENTS, 'fulfillment_account_country', ['reference' => '1-TP1', 'order_id' => 1, 'idempotency_key' => 'one'] + self::OF_KUWAIT],
        'provider_fulfillment_events' => [self::SHIPMENTS, 'fulfillment_account_country', ['source' => 'webhook', 'event_type' => 'status'] + self::OF_KUWAIT],
        'provider_api_logs' => [self::SHIPMENTS, 'fulfillment_account_id', ['operation' => 'cities', 'correlation_id' => 'one', 'method' => 'GET', 'url' => '/', 'fulfillment_account_id' => 4]],
        'provider_catalog_items' => [self::LISTS, 'country', ['external_id' => '9', 'payload' => '[]', 'payload_hash' => 'one', 'country' => 'KW']],
        'provider_product_mappings' => [self::LISTS, 'country', ['external_id' => '9', 'product_id' => 9, 'country' => 'KW']],
        'provider_sync_states' => [self::LISTS, 'country', ['capability' => 'products', 'country' => 'KW']],
        'provider_city_aliases' => [self::LISTS, 'country', ['alias' => 'salmiya', 'external_city_id' => '41125', 'country' => 'KW']],
        'provider_city_sync_runs' => [self::LISTS, 'country', ['verdict' => 'complete', 'country' => 'KW']],
    ];

    /** What each table refuses to store twice: within one account of a carrier now, and within the carrier before these two. */
    private const KEYS = [
        'provider_fulfillments' => ['provider', 'provider_reference'],
        'provider_catalog_items' => ['provider', 'external_id'],
        'provider_product_mappings' => ['provider', 'external_id', 'external_variant_id'],
        'provider_sync_states' => ['provider', 'capability'],
        'provider_city_aliases' => ['provider', 'alias'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // The history of a carrier's city readings comes with the address catalogue, which a shipment does without.
        $this->migration('2026_11_07_100200_create_provider_city_mapping_tables')->up();
        $this->migration(self::LISTS)->up();
    }

    public function test_neither_is_taken_back_while_any_record_names_a_countrys_own_account(): void
    {
        foreach (self::RECORDS as $table => [$migration, , $record]) {
            $id = DB::table($table)->insertGetId(['provider' => 'torod_point'] + $record);

            $this->assertRefusesToForget($migration, $table);
            $this->assertSame(array_keys(self::RECORDS), $this->tablesThatSayWhoseARecordIs(), 'a refused rollback has taken nothing back');

            DB::table($table)->delete($id);
        }
    }

    public function test_both_are_taken_back_and_run_again_where_every_record_is_the_platform_wide_accounts(): void
    {
        $shipment = ['reference' => '2-TP1', 'order_id' => 2, 'provider' => 'torod_point', 'idempotency_key' => 'two', 'provider_reference' => 'O7140001'];
        DB::table('provider_fulfillments')->insert($shipment + ['fulfillment_account_id' => 2, 'fulfillment_account_country' => '']);

        $this->migration(self::LISTS)->down();
        $this->migration(self::SHIPMENTS)->down();
        $this->assertSame([], $this->tablesThatSayWhoseARecordIs());
        $this->assertSame(array_keys(self::KEYS), $this->tablesThatRefuseTheSameTwice(withinOneAccount: false));
        $this->assertSame('O7140001', DB::table('provider_fulfillments')->value('provider_reference'));

        $this->migration(self::SHIPMENTS)->up();
        $this->migration(self::LISTS)->up();
        $this->assertSame(array_keys(self::RECORDS), $this->tablesThatSayWhoseARecordIs());
        $this->assertSame(array_keys(self::KEYS), $this->tablesThatRefuseTheSameTwice(withinOneAccount: true));
        $this->assertSame([], $this->tablesThatRefuseTheSameTwice(withinOneAccount: false));
        $this->assertSame('', DB::table('provider_fulfillments')->value('fulfillment_account_country'), 'a record that names no account is the platform-wide one\'s');
    }

    public function test_running_them_a_second_time_changes_nothing(): void
    {
        $tables = static fn (): array => array_map(static fn (string $table): array => [Schema::getColumns($table), Schema::getIndexes($table)], array_keys(self::RECORDS));
        $before = $tables();

        $this->migration(self::SHIPMENTS)->up();
        $this->migration(self::LISTS)->up();

        $this->assertSame($before, $tables());
    }

    /** Two companies are two customers of one carrier, and each is given its order numbers from the beginning. */
    public function test_two_accounts_may_be_given_one_reference_and_one_account_may_not_be_given_it_twice(): void
    {
        $shipment = static fn (int $order, string $country): array => [
            'reference' => "{$order}-TP1", 'order_id' => $order, 'provider' => 'torod_point', 'idempotency_key' => "key {$order}",
            'provider_reference' => 'O1', 'fulfillment_account_country' => $country,
        ];
        DB::table('provider_fulfillments')->insert($shipment(1, ''));
        DB::table('provider_fulfillments')->insert($shipment(2, 'KW'));
        $this->assertSame(2, DB::table('provider_fulfillments')->where('provider_reference', 'O1')->count());

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('provider_fulfillments')->insert($shipment(3, 'KW'));
    }

    private function assertRefusesToForget(string $migration, string $table): void
    {
        try {
            $this->migration($migration)->down();
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString("Rows of {$table} ", $refusal->getMessage());

            return;
        }

        $this->fail("the rollback went through while a row of {$table} names a country's own account");
    }

    /** @return list<string> */
    private function tablesThatSayWhoseARecordIs(): array
    {
        return array_keys(array_filter(self::RECORDS, static fn (array $record, string $table): bool => Schema::hasColumn($table, $record[1]), ARRAY_FILTER_USE_BOTH));
    }

    /** @return list<string> */
    private function tablesThatRefuseTheSameTwice(bool $withinOneAccount): array
    {
        return array_keys(array_filter(self::KEYS, static function (array $columns, string $table) use ($withinOneAccount): bool {
            $key = $withinOneAccount ? ['provider', self::RECORDS[$table][1], ...array_slice($columns, 1)] : $columns;

            return collect(Schema::getIndexes($table))->contains(static fn (array $index): bool => $index['unique'] && $index['columns'] === $key);
        }, ARRAY_FILTER_USE_BOTH));
    }

    private function migration(string $name): Migration
    {
        return require database_path("migrations/{$name}.php");
    }
}
