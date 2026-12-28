<?php

namespace Tests\Unit\Storefront;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\Storefront\OrderOnItsRoad;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The list of a customer's orders draws the road by the state alone: how far it has come, over how many stations, and when there is no road to draw. */
final class OrderOnItsRoadTest extends TestCase
{
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        // The words ask it for the language of the reader; empty, it answers the language of the application.
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_settings');
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string, string, list<string>, array{int, int}|null}> state, kind of order, kinds of goods, [reached, stations] */
    public static function orders(): array
    {
        return [
            'just placed' => ['pending', 'default_type', ['physical'], [1, 5]],
            'with the courier' => ['out_for_delivery', 'default_type', ['physical'], [4, 5]],
            'at the door' => ['delivered', 'default_type', ['physical', 'digital'], [5, 5]],
            'a file is not carried' => ['confirmed', 'default_type', ['digital'], [2, 3]],
            'a file that is there' => ['delivered', 'default_type', ['digital', 'digital'], [3, 3]],
            'off the road' => ['canceled', 'default_type', ['physical'], null],
            'bought at the till' => ['delivered', 'POS', ['physical'], null],
        ];
    }

    #[DataProvider('orders')]
    public function test_the_state_of_an_order_is_a_place_on_its_road(string $state, string $kind, array $goods, ?array $expected): void
    {
        $road = OrderOnItsRoad::byItsState(order: $this->orderOf(state: $state, kind: $kind, goods: $goods));

        $this->assertSame($expected, $road ? [$road->reached, count($road->stations)] : null);
        $this->assertSame($expected !== null && $expected[0] === $expected[1], (bool) $road?->hasArrived());
    }

    public function test_an_order_with_no_lines_is_not_called_digital(): void
    {
        $this->assertFalse(OrderOnItsRoad::isOnlyDigital(order: $this->orderOf(state: 'pending', kind: 'default_type', goods: [])));
    }

    private function orderOf(string $state, string $kind, array $goods): Order
    {
        $order = new Order();
        $order->forceFill(['order_status' => $state, 'order_type' => $kind]);
        $order->setRelation('details', collect($goods)->map(static fn (string $good): OrderDetail => (new OrderDetail())->forceFill(['product_details' => json_encode(['product_type' => $good])])));

        return $order;
    }
}
