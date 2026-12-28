<?php

namespace Tests\Feature\Vendor;

use App\Contracts\Repositories\WithdrawRequestRepositoryInterface;
use App\Services\Vendor\WhoWaitsForMoney;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffReportWorld;
use Tests\TestCase;

/** The requests of the shops for their money: what waits in each currency, and who stands first. */
class WhoWaitsForMoneyTest extends TestCase
{
    use BuildsStaffReportWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffReportTables();
        Schema::dropIfExists('withdraw_requests');
        Schema::create('withdraw_requests', function (Blueprint $table) {
            $table->id();
            foreach (['seller_id', 'delivery_man_id', 'withdrawal_method_id'] as $column) {
                $table->unsignedBigInteger($column)->nullable();
            }
            $table->string('amount')->default('0.00');
            $table->tinyInteger('approved')->default(0);
            $table->string('currency_code')->nullable();
            $table->json('withdrawal_method_fields')->nullable();
            $table->timestamps();
        });
        DB::table('sellers')->delete();
        DB::table('sellers')->insert(['id' => 1, 'f_name' => 'Noor', 'l_name' => 'Tajribi', 'status' => 'approved']);
        $this->ask(id: 1, amount: 100, currency: 'SAR', daysAgo: 2);
        $this->ask(id: 2, amount: 50, currency: 'SAR', daysAgo: 9);
        $this->ask(id: 3, amount: 7.5, currency: 'KWD', daysAgo: 4);
        $this->ask(id: 4, amount: 900, currency: 'SAR', daysAgo: 30, approved: 1);
        $this->ask(id: 5, amount: 20, currency: 'KWD', daysAgo: 1, approved: 2, sellerId: 99);
        $this->ask(id: 6, amount: 5, currency: 'SAR', daysAgo: 60, riderId: 8);
    }

    public function test_every_currency_is_a_stack_of_its_own_and_neither_a_decided_request_nor_a_riders_is_in_it(): void
    {
        $stacks = app(WhoWaitsForMoney::class)->stacks()
            ->map(static fn (array $stack): array => [$stack['money']->currencyCodes(), $stack['count'], $stack['amount'], $stack['since']->toDateString()])->all();

        $this->assertSame([[['SAR'], 2, 150.0, now()->subDays(9)->toDateString()], [['KWD'], 1, 7.5, now()->subDays(4)->toDateString()]], $stacks);
    }

    public function test_whoever_waits_longest_stands_first_and_the_decided_ones_follow_the_latest_first(): void
    {
        $this->assertSame([2, 3, 1, 5, 4], $this->listed(), 'a request whose seller is gone is on the list too');
        $this->assertSame([2, 3, 1], $this->listed(approved: 'pending'));
        $this->assertSame([2, 3, 1, 4], $this->listed(searchValue: 'Noor'));
    }

    public function test_the_next_page_keeps_what_was_searched(): void
    {
        $page = app(WithdrawRequestRepositoryInterface::class)->getListWhereNull(
            orderBy: ['whoever_waits_longest' => 'asc'], searchValue: 'Noor', filters: ['approved' => 'pending'], nullFilters: ['delivery_man_id'], relations: ['seller'], dataLimit: 1,
        );

        parse_str((string) parse_url($page->nextPageUrl(), PHP_URL_QUERY), $asked);
        $this->assertSame(['approved' => 'pending', 'searchValue' => 'Noor', 'page' => '2'], $asked);
    }

    /** @return list<int> */
    private function listed(?string $approved = null, ?string $searchValue = null): array
    {
        return app(WithdrawRequestRepositoryInterface::class)->getListWhereNull(
            orderBy: ['whoever_waits_longest' => 'asc'], searchValue: $searchValue, filters: ['approved' => $approved], nullFilters: ['delivery_man_id'], relations: ['seller'], dataLimit: 'all',
        )->pluck('id')->all();
    }

    private function ask(int $id, float $amount, string $currency, int $daysAgo, int $approved = 0, ?int $sellerId = 1, ?int $riderId = null): void
    {
        DB::table('withdraw_requests')->insert([
            'id' => $id, 'seller_id' => $riderId ? null : $sellerId, 'delivery_man_id' => $riderId, 'amount' => $amount, 'approved' => $approved,
            'currency_code' => $currency, 'created_at' => now()->subDays($daysAgo),
        ]);
    }
}
