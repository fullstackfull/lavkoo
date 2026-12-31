<?php

namespace Tests\Feature\Storefront;

use App\Models\CustomerSegment;
use App\Services\Commerce\SegmentResolver;
use App\Services\Commerce\SegmentRules;
use App\Services\Commerce\SegmentSizes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\CountsQueries;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * The page of the customer groups asks the database once how many stand in each; the shop asks one customer at a time. Both must name the same
 * customers, for every field, every operator and the edges of a day, or the page would count people the shop does not let in.
 */
class TheSizeOfACustomerGroupTest extends TestCase
{
    use BuildsProductCatalog;
    use SetsAnOperatingRule;
    use CountsQueries;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20 12:00:00');
        $this->refuseToDropCatalogTablesOutsideATestDatabase(connection: DB::connection());
        foreach (['orders', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', static function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        Schema::create('orders', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_guest')->default(false);
            $table->decimal('order_amount', 24, 3)->default(0);
            $table->string('order_status')->default('delivered');
            $table->string('currency_code')->nullable();
            $table->timestamps();
        });
        $this->operatingRule(key: 'system_default_currency', value: 0);

        foreach ([[1, 400, []], [2, 90, [[90, 40.5]]], [3, 30, [[30, 100], [2, 60.5]]], [4, 2, [[2, 500]]], [5, 0, [[0, 10], [0, 10], [0, 10]]], [6, 10, []]] as [$id, $joined, $orders]) {
            DB::table('users')->insert(['id' => $id, 'created_at' => now()->subDays($joined)]);
            foreach ($orders as [$ago, $amount]) {
                DB::table('orders')->insert(['customer_id' => $id, 'order_amount' => $amount, 'created_at' => now()->subDays($ago)]);
            }
        }
        // One second short of two days: a day that is not whole is not counted.
        DB::table('users')->insert(['id' => 7, 'created_at' => now()->subDays(2)->addSecond()]);
        // What was cancelled, failed or came back was not bought, and two currencies are not added up.
        DB::table('users')->insert(['id' => 8, 'created_at' => now()->subDays(60)]);
        foreach ([['canceled', 5000, null], ['failed', 5000, null], ['returned', 5000, null], ['delivered', 60, 'SAR'], ['pending', 45, 'SAR'], ['delivered', 80, 'KWD']] as [$status, $amount, $currency]) {
            DB::table('orders')->insert(['customer_id' => 8, 'order_amount' => $amount, 'order_status' => $status, 'currency_code' => $currency, 'created_at' => now()->subDays(5)]);
        }
        // A guest who gave the number of a customer is not that customer.
        DB::table('orders')->insert(['customer_id' => 6, 'is_guest' => 1, 'order_amount' => 999, 'created_at' => now()]);
    }

    protected function tearDown(): void
    {
        foreach (['orders', 'users', 'business_settings'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_a_group_holds_on_its_page_whom_the_shop_lets_into_it(): void
    {
        $rules = app(SegmentRules::class);
        $metrics = array_map(app(SegmentResolver::class)->metricsFor(...), range(1, 8));
        $tried = 0;

        foreach (SegmentRules::FIELDS as $field) {
            foreach (SegmentRules::OPERATORS as $operator) {
                foreach ([0, 1, 2, 2.5, 30, 90, 101] as $value) {
                    $rule = ['field' => $field, 'operator' => $operator, 'value' => $operator === 'between' ? [(float) $value, $value + 28.0] : (float) $value];
                    $expected = count(array_filter($metrics, static fn (array $one): bool => $rules->holds(rule: $rule, metrics: $one)));

                    $this->assertSame($expected, $this->sizeOf([$rule]), json_encode($rule));
                    $tried++;
                }
            }
        }

        $this->assertSame(4 * 7 * 7, $tried);
    }

    public function test_every_condition_must_be_true_and_a_group_without_one_holds_nobody(): void
    {
        $bought = [
            ['field' => 'orders_count', 'operator' => 'greater_than_or_equal', 'value' => 2.0],
            ['field' => 'total_spent', 'operator' => 'greater_than', 'value' => 100.0],
        ];
        $this->assertSame(2, $this->sizeOf($bought));
        $this->assertSame([3, 8], app(SegmentSizes::class)->membersOf(segment: $this->groupOf($bought))->orderBy('users.id')->pluck('users.id')->all());
        $this->assertSame([3, 105.0], [app(SegmentResolver::class)->metricsFor(8)['orders_count'], app(SegmentResolver::class)->metricsFor(8)['total_spent']]);
        $this->assertSame(0, app(SegmentSizes::class)->membersOf(segment: $this->groupOf([]))->count());
        $this->assertSame(0, $this->sizeOf([]));
        $this->assertSame(8, app(SegmentSizes::class)->of(segments: collect())['all']);
    }

    public function test_the_page_asks_once_for_all_its_groups(): void
    {
        $groups = collect([
            [['field' => 'orders_count', 'operator' => 'greater_than_or_equal', 'value' => 2.0]],
            [['field' => 'total_spent', 'operator' => 'between', 'value' => [100.0, 200.0]], ['field' => 'orders_count', 'operator' => 'greater_than', 'value' => 1.0]],
            [],
            [['field' => 'total_spent', 'operator' => 'greater_than', 'value' => 400.0]],
        ])->map(static fn (array $rules, int $at): CustomerSegment => (new CustomerSegment())->forceFill(['id' => $at + 1, 'name' => 'Test', 'status' => true, 'rules' => $rules]));
        $sizes = [];
        app(SegmentSizes::class)->of(segments: $groups);

        $asked = $this->queriesOf(function () use ($groups, &$sizes): void {
            $sizes = app(SegmentSizes::class)->of(segments: $groups);
        });

        $this->assertSame(1, $asked);
        $this->assertSame(['all' => 8, 'of' => [1 => 3, 2 => 2, 3 => 0, 4 => 1]], $sizes);
    }

    /** @param list<array<string, mixed>> $rules */
    private function sizeOf(array $rules): int
    {
        return app(SegmentSizes::class)->of(segments: collect([$this->groupOf($rules)]))['of'][9];
    }

    private function groupOf(array $rules): CustomerSegment
    {
        return (new CustomerSegment())->forceFill(['id' => 9, 'name' => 'Test', 'status' => true, 'rules' => $rules]);
    }
}
