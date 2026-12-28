<?php

namespace Tests\Feature\Monitoring;

use App\Services\Monitoring\Panels\OrderIntegrityPanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsTheOrderMoneyWorld;
use Tests\TestCase;

/**
 * The orders panel holds an order's total against its lines to the smallest coin of the order's own currency (m:882): five fils are money in Kuwait, and the
 * same thousandths of a riyal are nothing anybody can pay.
 */
class AnOrdersTotalIsJudgedInItsOwnCurrencyTest extends TestCase
{
    use BuildsTheOrderMoneyWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheOrderMoneyWorld();
    }

    public function test_five_fils_away_from_its_lines_is_listed_and_half_a_halala_is_not(): void
    {
        foreach ([1 => 'KW', 2 => 'SA', 3 => 'BH'] as $id => $market) {
            $this->aSale(id: $id, market: $market);
        }
        DB::table('orders')->whereIn('id', [1, 2])->increment('order_amount', 0.005);
        DB::table('orders')->update(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);

        $finding = $this->totalsThatDoNotMatch();

        $this->assertSame('ok', $finding['state']);
        $this->assertSame(1, $finding['count']);
        $this->assertStringContainsString('a difference of 0.005', json_encode($finding), 'the difference is shown with the decimals the dinar has');
    }

    public function test_an_order_one_whole_coin_away_is_listed_in_every_currency(): void
    {
        $this->aSale(id: 1, market: 'KW');
        $this->aSale(id: 2, market: 'SA');
        DB::table('orders')->where('id', 1)->increment('order_amount', 0.001);
        DB::table('orders')->where('id', 2)->increment('order_amount', 0.01);
        DB::table('orders')->update(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);

        $this->assertSame(2, $this->totalsThatDoNotMatch()['count']);
    }

    public function test_the_money_of_two_currencies_is_never_added_up(): void
    {
        $this->aSale(id: 1, market: 'KW');
        $this->aSale(id: 2, market: 'SA');
        DB::table('orders')->increment('order_amount', 1);
        DB::table('orders')->update(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()]);

        $panel = app(OrderIntegrityPanel::class)->data('24h', Request::create('/'));
        $amounts = DB::table('orders')->orderBy('id')->pluck('order_amount')->map(fn ($amount): float => (float) $amount)->all();

        $this->assertNull($panel['summary']['amount_implicated']);
        $this->assertEqualsCanonicalizing([['currency' => 'KWD', 'amount' => $amounts[0]], ['currency' => 'SAR', 'amount' => $amounts[1]]], $panel['summary']['money']);
        $this->assertCount(2, $this->totalsThatDoNotMatch()['money']);
    }

    /** @return array<string, mixed> */
    private function totalsThatDoNotMatch(): array
    {
        $findings = app(OrderIntegrityPanel::class)->data('24h', Request::create('/'))['findings'];

        return collect($findings)->firstWhere('key', 'order_totals_that_do_not_match_their_lines');
    }
}
