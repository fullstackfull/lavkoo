<?php

namespace Tests\Feature\Performance;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** A delivery writes to the wallet of its own shop and holds no other: the wallet is found by its owner, not by reading every wallet. */
class TheWalletOfAShopIsFoundByItTest extends TestCase
{
    private const OWNER_OF = ['seller_wallets' => 'seller_id', 'deliveryman_wallets' => 'delivery_man_id', 'order_transactions' => 'order_id'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::OWNER_OF as $table => $owner) {
            Schema::dropIfExists($table);
            Schema::create($table, static function (Blueprint $blueprint) use ($owner): void {
                $blueprint->id();
                $blueprint->unsignedBigInteger($owner)->nullable();
            });
        }
    }

    protected function tearDown(): void
    {
        foreach (array_keys(self::OWNER_OF) as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_each_row_is_found_by_its_owner_and_a_second_run_adds_nothing(): void
    {
        $this->migration()->up();
        $this->migration()->up();

        foreach (self::OWNER_OF as $table => $owner) {
            $this->assertCount(1, array_filter(Schema::getIndexes($table), static fn (array $index): bool => $index['columns'][0] === $owner), $table);
        }

        $this->migration()->down();
        foreach (array_keys(self::OWNER_OF) as $table) {
            $this->assertFalse(Schema::hasIndex($table, $table . '_of_one_owner_index'), $table);
        }
    }

    public function test_an_installation_without_one_of_the_tables_is_passed_over(): void
    {
        Schema::dropIfExists('deliveryman_wallets');

        $this->migration()->up();
        $this->migration()->down();

        $this->assertFalse(Schema::hasTable('deliveryman_wallets'));
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2027_03_29_100000_find_the_wallet_and_the_books_of_one_owner.php');
    }
}
