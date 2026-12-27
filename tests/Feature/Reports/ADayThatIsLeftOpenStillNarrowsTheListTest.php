<?php

namespace Tests\Feature\Reports;

use App\Repositories\LoyaltyPointTransactionRepository;
use App\Repositories\ReviewRepository;
use App\Repositories\WalletTransactionRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The filter windows offer a first and a last day, and either may be left empty: the other one still counts, for the list and for its totals. */
class ADayThatIsLeftOpenStillNarrowsTheListTest extends TestCase
{
    /** @return array<string, array{array<string, string>, list<int>}> */
    public static function days(): array
    {
        return [
            'no day' => [[], [1, 2, 4]],
            'only the first' => [['from' => '2026-05-10'], [2, 4]],
            'only the last' => [['to' => '2026-05-10'], [1, 2]],
            'both' => [['from' => '2026-05-10', 'to' => '2026-05-10'], [2]],
        ];
    }

    /**
     * @param array<string, string> $asked
     * @param list<int> $rows
     */
    #[DataProvider('days')]
    public function test_the_reviews_and_the_totals_of_the_two_ledgers_follow_the_days(array $asked, array $rows): void
    {
        $this->three();
        $filters = $asked + ['from' => null, 'to' => null, 'transaction_type' => null, 'customer_id' => null];

        $this->assertSame($rows, app(ReviewRepository::class)->getListWhereIn(globalScope: false, orderBy: ['id' => 'asc'], filters: $filters, dataLimit: 'all')->pluck('id')->all());
        $this->assertSame(array_sum($rows), (int) app(WalletTransactionRepository::class)->getListWhereSelect(filters: $filters, dataLimit: 'all')[0]->total_credit);
        $this->assertSame(array_sum($rows), (int) app(LoyaltyPointTransactionRepository::class)->getListWhereSelect(filters: $filters, dataLimit: 'all')[0]->total_credit);
    }

    /** Three rows of each kind on three days, whose credit is their own number. */
    private function three(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        foreach (['wallet_transactions', 'loyalty_point_transactions'] as $ledger) {
            Schema::create($ledger, function (Blueprint $table) {
                $table->id();
                $table->decimal('credit', 24, 3)->default(0);
                $table->decimal('debit', 24, 3)->default(0);
                $table->timestamps();
            });
        }
        foreach ([1 => '2026-05-01 12:00:00', 2 => '2026-05-10 23:30:00', 4 => '2026-05-20 12:00:00'] as $id => $day) {
            DB::table('reviews')->insert(['id' => $id, 'created_at' => $day]);
            DB::table('wallet_transactions')->insert(['id' => $id, 'credit' => $id, 'created_at' => $day]);
            DB::table('loyalty_point_transactions')->insert(['id' => $id, 'credit' => $id, 'created_at' => $day]);
        }
    }
}
