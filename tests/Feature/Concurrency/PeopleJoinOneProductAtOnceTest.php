<?php

namespace Tests\Feature\Concurrency;

use App\Models\ProductCard;
use App\Models\ProductCardOffer;
use App\Models\ProductCardRequest;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SharesCards;
use Tests\TestCase;

/** Several processes at the same instant against a real MySQL or MariaDB: a product never stands on two cards, and a pair waits once. Skipped on SQLite. */
class PeopleJoinOneProductAtOnceTest extends TestCase
{
    use SharesCards;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
        $this->openTheShopOfCards();
    }

    protected function tearDown(): void
    {
        if (isset($this->shop)) {
            $this->closeTheWholeShop();
        }
        parent::tearDown();
    }

    public function test_one_pair_joined_by_several_people_makes_one_card(): void
    {
        $request = $this->request(product: self::OURS, with: self::HOUSE);

        $reports = ConcurrentRunner::run('product_cards.join', array_fill(0, 4, ['request_id' => $request->id]));

        $this->assertSame([true, true, true, true], array_column($reports, 'ok'), json_encode($reports));
        $this->assertCount(1, array_filter(array_column(array_column($reports, 'result'), 'card')));
        $this->assertSame([1, 2], [ProductCard::query()->count(), ProductCardOffer::query()->count()]);
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports));
    }

    public function test_three_pairs_of_three_products_end_on_one_card_or_wait_and_never_on_two(): void
    {
        $pairs = [[self::OURS, self::HOUSE], [self::THEIRS, self::HOUSE], [self::OURS, self::THEIRS]];
        $requests = array_map(fn (array $pair): array => ['request_id' => $this->request(product: $pair[0], with: $pair[1])->id], $pairs);

        $reports = ConcurrentRunner::run('product_cards.join', $requests);

        $this->assertSame([true, true, true], array_column($reports, 'ok'), json_encode($reports));
        $joined = ProductCardRequest::query()->where('status', ProductCardRequest::JOINED)->count();
        $this->assertSame([1, $joined + 1], [ProductCard::query()->count(), ProductCardOffer::query()->count()]);
        $this->assertSame(range(1, $joined + 1), ProductCardOffer::query()->orderBy('place')->pluck('place')->all());
    }

    public function test_a_seller_who_asks_several_times_at_once_leaves_one_request(): void
    {
        $asked = ['product_id' => self::OURS, 'with_product_id' => self::HOUSE, 'seller_id' => WholeShop::SHOP_ID];

        $reports = ConcurrentRunner::run('product_cards.ask', array_fill(0, 4, $asked));

        $this->assertSame([true, true, true, true], array_column($reports, 'ok'), json_encode($reports));
        $this->assertSame(1, DB::table('product_card_requests')->count());
    }
}
