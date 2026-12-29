<?php

namespace Tests\Feature\Deals;

use App\Models\DealOfTheDay;
use App\Services\Deals\NichesOfTheDay;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\CountsQueries;
use Tests\TestCase;

/** The page of the deal of the day shows the deal customers see now, says when they do not see it, and shows the one that stood there before. */
class TheNicheOfTheDayHoldsOneDealTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use CountsQueries;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        DB::table('deal_of_the_days')->delete();
    }

    public function test_the_newest_deal_that_is_switched_on_stands_in_the_niche_and_the_last_that_was_switched_off_stood_there_before(): void
    {
        $product = 71;
        $this->insertStaffProduct(id: $product, country: 'SA');
        $this->deal(title: 'LONG-AGO', product: $product, isOn: false, changed: '2027-01-01');
        $this->deal(title: 'BEFORE', product: $product, isOn: false, changed: '2027-01-09');
        $this->deal(title: 'AN-OLDER-ONE-LEFT-ON', product: $product, isOn: true, changed: '2027-01-05');
        $this->deal(title: 'TODAY', product: $product, isOn: true, changed: '2027-01-10');

        $niche = app(NichesOfTheDay::class)->all()->sole();

        $this->assertSame('TODAY', $niche['deal']->title);
        $this->assertSame('BEFORE', $niche['before']?->title);
    }

    public function test_a_deal_whose_product_is_gone_is_shown_and_said_to_be_unseen(): void
    {
        $this->deal(title: 'NOBODY-SEES-IT', product: 987654, isOn: true, changed: '2027-01-10');

        $niche = app(NichesOfTheDay::class)->all()->sole();

        $this->assertSame('NOBODY-SEES-IT', $niche['deal']->title);
        $this->assertFalse($niche['isSeen']);
        $this->assertNull($niche['before']);
    }

    public function test_every_market_has_a_niche_of_its_own(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        $this->insertStaffProduct(id: 71, country: 'SA');
        $this->insertStaffProduct(id: 72, country: 'KW');
        $this->deal(title: 'IN-KUWAIT', product: 72, isOn: true, changed: '2027-01-10');
        $this->deal(title: 'IN-SAUDI-ARABIA', product: 71, isOn: true, changed: '2027-01-10');

        $niches = app(NichesOfTheDay::class)->all();

        $this->assertSame(['KW' => 'IN-KUWAIT', 'SA' => 'IN-SAUDI-ARABIA'], $niches->map(static fn (array $niche): string => $niche['deal']->title)->sortKeys()->all());
    }

    public function test_no_deal_leaves_no_niche(): void
    {
        $this->assertTrue(app(NichesOfTheDay::class)->all()->isEmpty());
    }

    public function test_the_page_asks_no_more_for_many_deals_than_for_two(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        $this->dealsOfManyProducts(from: 71, to: 72);
        $niches = static fn () => app(NichesOfTheDay::class)->all();
        $niches();
        $ofTwo = $this->queriesOf($niches);

        $this->dealsOfManyProducts(from: 73, to: 84);

        $this->assertSame($ofTwo, $this->queriesOf($niches));
    }

    private function dealsOfManyProducts(int $from, int $to): void
    {
        foreach (range($from, $to) as $product) {
            $this->insertStaffProduct(id: $product, country: $product % 2 === 0 ? 'SA' : 'KW');
            $this->deal(title: 'NOW-' . $product, product: $product, isOn: true, changed: '2027-01-10');
            $this->deal(title: 'BEFORE-' . $product, product: $product, isOn: false, changed: '2027-01-09');
        }
    }

    private function deal(string $title, int $product, bool $isOn, string $changed): void
    {
        DealOfTheDay::query()->insert(['title' => $title, 'product_id' => $product, 'discount' => 0, 'discount_type' => 'percent', 'status' => $isOn, 'created_at' => $changed, 'updated_at' => $changed]);
    }
}
