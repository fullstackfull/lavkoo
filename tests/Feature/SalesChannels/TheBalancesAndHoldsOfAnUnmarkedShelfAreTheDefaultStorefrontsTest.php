<?php

namespace Tests\Feature\SalesChannels;

use App\Models\InventoryLocation;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\TestCase;

/**
 * C-05's first criterion: the Saudi locations, balances and reservations that already exist are READ AS the default storefront's by a
 * written rule, and no data is rewritten to make that true.
 *
 * The locations half was pinned when the column was added. The two CHILD tables were not exercised at all, which is the stated reason the
 * criterion stayed CODED -- and they are the half where the rule is easiest to get wrong, because they carry no market of their own: a
 * balance and a hold belong to whichever market their SHELF belongs to (`derived` in `docs/gcc/table-ownership.json`), so the rule has to
 * be read through the parent and not restated. A second record of one fact is a second record that can disagree.
 *
 * What is pinned here, and deliberately not more: the OWNERSHIP question -- whose are these rows -- answered through the shelf, for the
 * three states a shelf can be in (unmarked, marked this market, marked another). Narrowing every READER of the two tables is this card's
 * pool criterion and G1-05's slices 5 and 6, and nothing here claims it.
 */
class TheBalancesAndHoldsOfAnUnmarkedShelfAreTheDefaultStorefrontsTest extends TestCase
{
    use BuildsSalesChannelSchema;

    private const SAUDI = 'SA';

    private const KUWAIT = 'KW';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSalesChannelSchema();
        app(InventoryLocationMarket::class)->forget();
    }

    public function test_neither_child_table_carries_a_market_of_its_own_so_there_is_one_record_of_the_fact(): void
    {
        foreach (['inventory_location_balances', 'inventory_reservations'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
            $this->assertFalse(
                Schema::hasColumn($table, StorefrontMarketRows::COLUMN),
                $table . ' now carries a market of its own: it is classified `derived` and must read its shelf\'s, or the two records can disagree',
            );
        }
    }

    public function test_the_rows_that_already_exist_are_untouched_and_nothing_backfills_a_market(): void
    {
        [$torod] = app(InventoryLocationService::class)->ensureDefaults();
        $balanceId = $this->aBalanceOn($torod, productId: 10, available: 7);
        $reservationId = $this->aHoldOn($torod, productId: 10, quantity: 2);

        $balance = DB::table('inventory_location_balances')->find($balanceId);
        $reservation = DB::table('inventory_reservations')->find($reservationId);

        $this->assertSame([7, 2], [(int) $balance->available, (int) $reservation->quantity], 'an existing figure was changed by the market work');
        $this->assertNull($torod->fresh()->storefront_country, 'the Saudi shelf was stamped with a market nobody declared');
        $this->assertSame([(int) $torod->id, (int) $torod->id], [(int) $balance->location_id, (int) $reservation->location_id]);
    }

    public function test_an_unmarked_shelfs_balances_and_holds_are_read_as_the_default_storefronts(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        app(InventoryLocationMarket::class)->forget();
        [$torod] = app(InventoryLocationService::class)->ensureDefaults();
        $this->aBalanceOn($torod, productId: 10, available: 7);
        $this->aHoldOn($torod, productId: 10, quantity: 2);

        $this->assertSame([7], $this->balancesOfTheShelvesOf(self::SAUDI), 'the balance of an unmarked shelf is not read as the default storefront\'s');
        $this->assertSame([2], $this->holdsOfTheShelvesOf(self::SAUDI));

        $this->assertSame([], $this->balancesOfTheShelvesOf(self::KUWAIT), 'Kuwait was shown the default storefront\'s balance');
        $this->assertSame([], $this->holdsOfTheShelvesOf(self::KUWAIT));
    }

    public function test_a_shelf_of_another_market_keeps_its_balances_and_holds_to_itself(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        app(InventoryLocationMarket::class)->forget();
        [$torod] = app(InventoryLocationService::class)->ensureDefaults();
        $kuwaiti = $this->aShelfOf(self::KUWAIT);

        $this->aBalanceOn($torod, productId: 10, available: 7);
        $this->aBalanceOn($kuwaiti, productId: 11, available: 3);
        $this->aHoldOn($torod, productId: 10, quantity: 2);
        $this->aHoldOn($kuwaiti, productId: 11, quantity: 1);

        $this->assertSame([7], $this->balancesOfTheShelvesOf(self::SAUDI), 'the Kuwaiti shelf\'s balance was counted as Saudi');
        $this->assertSame([3], $this->balancesOfTheShelvesOf(self::KUWAIT), 'Kuwait saw a figure that is not on its own shelf');
        $this->assertSame([2], $this->holdsOfTheShelvesOf(self::SAUDI));
        $this->assertSame([1], $this->holdsOfTheShelvesOf(self::KUWAIT));
    }

    /** The rule applies to nothing while storefronts are off: every market's question answers every row, which is this platform today. */
    public function test_while_storefronts_are_off_the_rule_narrows_nothing_at_all(): void
    {
        [$torod] = app(InventoryLocationService::class)->ensureDefaults();
        $kuwaiti = $this->aShelfOf(self::KUWAIT);
        $this->aBalanceOn($torod, productId: 10, available: 7);
        $this->aBalanceOn($kuwaiti, productId: 11, available: 3);

        $this->assertFalse(app(InventoryLocationMarket::class)->applies());
        $this->assertSame([3, 7], $this->balancesOfTheShelvesOf(self::SAUDI), 'the rule narrowed something while storefronts are off');
        $this->assertSame([3, 7], $this->balancesOfTheShelvesOf(self::KUWAIT));
    }

    /** @return list<int> the available figures of the balances whose SHELF belongs to this market, read through the shelf and never restated */
    private function balancesOfTheShelvesOf(string $country): array
    {
        $shelves = app(InventoryLocationMarket::class)->narrow(InventoryLocation::query(), $country)->pluck('id')->all();

        return DB::table('inventory_location_balances')->whereIn('location_id', $shelves)->orderBy('available')->pluck('available')->map(static fn ($available): int => (int) $available)->all();
    }

    /** @return list<int> */
    private function holdsOfTheShelvesOf(string $country): array
    {
        $shelves = app(InventoryLocationMarket::class)->narrow(InventoryLocation::query(), $country)->pluck('id')->all();

        return DB::table('inventory_reservations')->whereIn('location_id', $shelves)->orderBy('quantity')->pluck('quantity')->map(static fn ($quantity): int => (int) $quantity)->all();
    }

    private function aShelfOf(string $country): InventoryLocation
    {
        return InventoryLocation::create([
            'code' => 'shelf-' . strtolower($country), 'name' => 'Shelf ' . $country, 'type' => InventoryLocation::TYPE_OWN,
            'provider' => null, 'source_of_truth' => InventoryLocation::TRUTH_MANUAL, 'storefront_sellable' => true,
            'publishable_channels' => [], 'is_active' => true, 'seller_id' => 0, StorefrontMarketRows::COLUMN => $country,
        ]);
    }

    private function aBalanceOn(InventoryLocation $location, int $productId, int $available): int
    {
        return (int) DB::table('inventory_location_balances')->insertGetId([
            'location_id' => $location->id, 'product_id' => $productId, 'variant_key' => '', 'sku' => 'SKU-' . $productId,
            'available' => $available, 'total' => $available, 'quality' => 'confirmed', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function aHoldOn(InventoryLocation $location, int $productId, int $quantity): int
    {
        return (int) DB::table('inventory_reservations')->insertGetId([
            'location_id' => $location->id, 'product_id' => $productId, 'variant_key' => '', 'sku' => 'SKU-' . $productId,
            'quantity' => $quantity, 'reservation_key' => 'hold-' . $location->id . '-' . $productId, 'state' => 'reserved',
            'reserved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
