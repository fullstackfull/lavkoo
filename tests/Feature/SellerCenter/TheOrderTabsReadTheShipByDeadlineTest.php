<?php

namespace Tests\Feature\SellerCenter;

use App\Models\Seller;
use App\Services\SellerCenter\Lists\OrderList;
use App\Services\SellerIntelligence\DailyBriefingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\TestCase;

/**
 * An order is due 24 hours after it was placed. "SLA risk" is what is late or due within the hours in which the countdown of the row is amber or red,
 * and "Late" is what is late; until now both showed every order that was not shipped.
 */
final class TheOrderTabsReadTheShipByDeadlineTest extends TestCase
{
    use BuildsSellerMarketWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->giveOrdersTheColumnsTheAnswerCarries();
        Schema::table('products', static function (Blueprint $table): void {
            $table->string('added_by')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
        });
        foreach ([101 => ['pending', 2], 102 => ['confirmed', 15], 103 => ['processing', 17], 104 => ['processing', 25], 105 => ['delivered', 40]] as $order => [$status, $hoursAgo]) {
            DB::table('orders')->where('id', $order)->update(['order_status' => $status, 'created_at' => now()->subHours($hoursAgo)]);
        }
        $this->actingAs(Seller::query()->findOrFail(self::SELLER), 'seller');
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: list<int>}> */
    public static function tabs(): array
    {
        return [
            'at risk: due within eight hours, or late' => ['sla_risk', [104, 103]],
            'late' => ['late', [104]],
            'to ship today stays as it was' => ['ship_today', [104, 103, 102]],
        ];
    }

    #[DataProvider('tabs')]
    public function test_a_tab_shows_the_orders_its_name_says_and_counts_the_same(string $tab, array $expected): void
    {
        $request = Request::create('/vendor/orders', parameters: ['view' => $tab]);
        $list = app(OrderList::class);
        $counts = array_column($list->views(sellerId: self::SELLER, request: $request, baseUrl: '/vendor/orders'), 'count', 'key');

        $this->assertSame($expected, collect($list->paginate(sellerId: self::SELLER, request: $request)->items())->pluck('id')->all());
        $this->assertSame(count($expected), $counts[$tab]);
    }

    public function test_the_countdown_of_a_row_agrees_with_the_tab_it_is_on(): void
    {
        $list = app(OrderList::class);
        $atRisk = $list->paginate(sellerId: self::SELLER, request: Request::create('/vendor/orders', parameters: ['view' => 'sla_risk']));

        $this->assertSame(['breached', 'soon'], array_map(static fn(object $order): string => $list->slaFor($order)['state'], $atRisk->items()));
    }

    public function test_the_tile_that_leads_to_the_tab_counts_what_the_tab_shows(): void
    {
        $this->assertSame(2, app(DailyBriefingService::class)->forSeller(self::SELLER)['waiting']['sla_at_risk']);
    }
}
