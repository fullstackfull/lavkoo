<?php

namespace Tests\Feature\AdminPanel;

use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderEditHistory;
use App\Models\OrderStatusHistory;
use App\Services\Orders\FileOfAnOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffReportWorld;
use Tests\TestCase;

/** What the page of an order says of it: where it stands on its road, which ways out are offered, what happened, and how busy a rider is. */
class TheFileOfAnOrderTest extends TestCase
{
    use BuildsStaffReportWorld;

    private FileOfAnOrder $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStaffReportTables();
        $this->file = new FileOfAnOrder();
    }

    /**
     * @param list<array{0: string, 1: string, 2?: ?string}> $moments the status, the hour, and what was said
     * @param list<string> $editedAt
     */
    private function anOrder(string $status, array $moments = [], array $editedAt = []): Order
    {
        $order = (new Order())->forceFill(['id' => 1, 'order_status' => $status, 'created_at' => '2026-12-01 08:00:00']);
        $order->setRelation('orderStatusHistory', collect($moments)->map(static fn (array $moment, int $place): OrderStatusHistory => (new OrderStatusHistory())->forceFill([
            'id' => $place + 1, 'status' => $moment[0], 'user_type' => 'customer', 'created_at' => "2026-12-01 {$moment[1]}:00", 'cause' => $moment[2] ?? null,
        ])));
        $order->setRelation('orderEditHistory', collect($editedAt)->map(static fn (string $hour): OrderEditHistory => (new OrderEditHistory())->forceFill([
            'edited_user_name' => 'Layan', 'created_at' => "2026-12-01 {$hour}:00",
        ])));

        return $order;
    }

    /** @return array<string, array{string, bool, ?string, list<string>}> the status, whether it is files only, the next stop, and the state of every stop */
    public static function placesOnTheRoad(): array
    {
        return [
            'waiting' => ['pending', false, 'confirmed', ['here', 'ahead', 'ahead', 'ahead', 'ahead']],
            'on its way' => ['out_for_delivery', false, 'delivered', ['behind', 'behind', 'behind', 'here', 'ahead']],
            'delivered' => ['delivered', false, null, ['behind', 'behind', 'behind', 'behind', 'here']],
            'files are neither packed nor carried' => ['confirmed', true, 'delivered', ['behind', 'here', 'ahead']],
            'files that were packed after all' => ['processing', true, 'out_for_delivery', ['behind', 'behind', 'here', 'ahead', 'ahead']],
        ];
    }

    /** @param list<string> $states */
    #[DataProvider('placesOnTheRoad')]
    public function test_it_stands_at_its_status(string $status, bool $isOnlyFiles, ?string $next, array $states): void
    {
        $road = $this->file->road(order: $this->anOrder($status), isOnlyFiles: $isOnlyFiles);

        $this->assertSame($next, $road['next']);
        $this->assertSame($states, array_column($road['stops'], 'state'));
        $this->assertFalse($road['isOffTheRoad']);
        $this->assertSame(['canceled', 'failed', 'returned'], array_column($road['exits'], 'key'));
    }

    public function test_an_order_that_left_the_road_left_it_where_it_had_come_to(): void
    {
        $road = $this->file->road(order: $this->anOrder('canceled', [['pending', '08:00'], ['confirmed', '09:00'], ['canceled', '10:00']]), isOnlyFiles: false);

        $this->assertTrue($road['isOffTheRoad']);
        $this->assertNull($road['next']);
        $this->assertSame(1, $road['at']);
        $this->assertSame(['behind', 'behind', 'ahead', 'ahead', 'ahead'], array_column($road['stops'], 'state'));
        $exits = array_column($road['exits'], null, 'key');
        $this->assertSame([1, true, '10:00'], [$exits['canceled']['after'], $exits['canceled']['isAt'], $exits['canceled']['when']->format('H:i')]);
    }

    public function test_a_stop_behind_it_says_when_and_one_ahead_of_it_says_nothing(): void
    {
        $road = $this->file->road(order: $this->anOrder('confirmed', [['confirmed', '09:00'], ['processing', '09:30'], ['confirmed', '11:00']]), isOnlyFiles: false);

        $this->assertSame(['08:00', '11:00', null, null, null], array_map(static fn (array $stop): ?string => $stop['when']?->format('H:i'), $road['stops']));
    }

    public function test_its_story_begins_with_the_latest_and_names_what_was_changed(): void
    {
        $story = $this->file->story(order: $this->anOrder('failed', [['confirmed', '09:00'], ['failed', '12:00', 'Nobody opened']], editedAt: ['10:00']));

        $this->assertSame(['failed', null, 'confirmed', 'pending'], $story->pluck('status')->all());
        $this->assertSame(['Nobody opened', null, null, null], $story->pluck('why')->all());
        $this->assertSame('Layan', $story[1]['by']);
        $this->assertTrue($story->every(static fn (array $moment): bool => $moment['when'] instanceof Carbon));
    }

    public function test_what_happened_within_one_minute_is_told_in_the_order_it_happened(): void
    {
        $story = $this->file->story(order: $this->anOrder('canceled', [['confirmed', '08:00'], ['canceled', '08:00']]));

        $this->assertSame(['canceled', 'confirmed', 'pending'], $story->pluck('status')->all());
    }

    public function test_only_an_address_with_coordinates_has_a_place_on_the_map(): void
    {
        $this->assertTrue(FileOfAnOrder::hasAPlace((object) ['latitude' => '21.54', 'longitude' => '39.17']));
        foreach ([null, (object) [], (object) ['latitude' => '0', 'longitude' => 0], (object) ['latitude' => null, 'longitude' => '']] as $address) {
            $this->assertFalse(FileOfAnOrder::hasAPlace($address));
        }
    }

    public function test_an_address_is_the_same_only_when_every_line_of_it_is(): void
    {
        $home = ['contact_person_name' => 'Salma', 'phone' => '1', 'city' => 'Jeddah', 'address' => 'Street 1'];

        $this->assertTrue(FileOfAnOrder::isTheSameAddress((object) $home, (object) ($home + ['id' => 9])));
        $this->assertFalse(FileOfAnOrder::isTheSameAddress((object) $home, (object) (['phone' => '2'] + $home)));
        $this->assertFalse(FileOfAnOrder::isTheSameAddress(null, null));
    }

    public function test_the_orders_a_rider_has_in_hand_are_those_not_arrived_yet(): void
    {
        $this->insertStaffProduct(id: 1, country: 'SA');
        foreach (['confirmed', 'out_for_delivery', 'delivered', 'canceled'] as $place => $status) {
            $this->insertStaffOrder(id: 101 + $place, products: [1], extra: ['order_status' => $status, 'delivery_man_id' => 5]);
        }
        $riders = collect([(new DeliveryMan())->forceFill(['id' => 5]), (new DeliveryMan())->forceFill(['id' => 6])]);

        $this->assertSame([5 => 2], $this->file->ordersInHand(riders: $riders)->map(static fn (mixed $count): int => (int) $count)->all());
        DB::enableQueryLog();
        $this->assertSame([], $this->file->ordersInHand(riders: collect())->all());
        $this->assertSame([], DB::getQueryLog());
    }
}
