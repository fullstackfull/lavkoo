<?php

namespace Tests\Feature\SellerV3;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsSellerApiWorld;
use Tests\TestCase;

/**
 * The two seller lists that carry an order count per delivery man: `top-delivery-man` and `delivery-man/list`.
 *
 * Both eager-load the `orders` relation with `COUNT(delivery_man_id) as count` and neither grouped by that column, which is wrong
 * in two different ways on the two kinds of server, and only one of them is loud:
 *
 *  - a server running ONLY_FULL_GROUP_BY -- **MySQL 8's own default sql_mode** -- refuses the statement with
 *    `1140 Mixing of GROUP columns with no GROUP columns is illegal if there is no GROUP BY clause`, so the endpoint answers 500
 *    and the seller app's delivery-man screens are simply dead;
 *  - a lenient server answers ONE row for the whole eager load, holding the total across every delivery man asked about and an
 *    arbitrary one of their ids, so one driver was shown everybody's orders and the others were shown none.
 *
 * SQLite answers that one row as well, which is why the suite did not see this until the seller API ran on MariaDB. The counts
 * below are therefore asserted per driver rather than only as a 200: they fail on a lenient server too.
 */
class DeliveryManOrderCountsTest extends TestCase
{
    use BuildsSellerApiWorld;

    private const ANDERS = 8;
    private const BAKER = 9;
    private const DELIVERED_BY_ANDERS = 1;
    private const DELIVERED_BY_BAKER = 3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();
        $this->createDeliveryManTables();
        $this->seedTwoDriversWithDifferentOrderCounts();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    public function test_the_top_delivery_man_list_counts_each_drivers_own_orders_and_names_the_best_first(): void
    {
        $response = $this->sellerApi('GET', 'top-delivery-man?limit=10&offset=1');

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(
            ['Anders' => self::DELIVERED_BY_ANDERS, 'Baker' => self::DELIVERED_BY_BAKER],
            $this->countsByLastName($response->json('delivery_man')),
        );
        $this->assertSame(['Baker', 'Anders'], array_column($response->json('delivery_man'), 'l_name'));
    }

    public function test_the_delivery_man_list_counts_each_drivers_own_orders(): void
    {
        $response = $this->sellerApi('GET', 'delivery-man/list?limit=10&offset=1');

        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
        $this->assertSame(
            ['Anders' => self::DELIVERED_BY_ANDERS, 'Baker' => self::DELIVERED_BY_BAKER],
            $this->countsByLastName($response->json('delivery_man')),
        );
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $deliveryMen
     * @return array<string, int>
     */
    private function countsByLastName(?array $deliveryMen): array
    {
        $counts = [];
        foreach ($deliveryMen ?? [] as $deliveryMan) {
            $counts[$deliveryMan['l_name']] = (int) ($deliveryMan['orders'][0]['count'] ?? 0);
        }
        ksort($counts);

        return $counts;
    }

    private function seedTwoDriversWithDifferentOrderCounts(): void
    {
        $driver = function (int $id, string $firstName, string $lastName, int $delivered): void {
            DB::table('delivery_men')->insert([
                'id' => $id, 'seller_id' => self::SELLER, 'f_name' => $firstName, 'l_name' => $lastName,
                'phone' => '0555000' . $id, 'email' => strtolower($lastName) . '@example.test',
            ]);
            for ($order = 0; $order < $delivered; $order++) {
                DB::table('orders')->insert([
                    'delivery_man_id' => $id, 'seller_id' => self::SELLER, 'seller_is' => 'seller', 'order_status' => 'delivered',
                ]);
            }
        };
        $driver(self::ANDERS, 'Ali', 'Anders', self::DELIVERED_BY_ANDERS);
        $driver(self::BAKER, 'Bader', 'Baker', self::DELIVERED_BY_BAKER);
    }

    private function createDeliveryManTables(): void
    {
        $this->createSellerApiTable('delivery_men', function (Blueprint $table) {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('identity_number')->nullable();
            $table->string('identity_image')->nullable();
            $table->string('image')->nullable();
            $table->string('password')->nullable();
            $table->string('auth_token')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->string('order_status')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->integer('rating')->default(5);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        $this->createSellerApiTable('storages', function (Blueprint $table) {
            $table->string('data_type');
            $table->string('data_id', 100);   // 2024_05_30_101603_create_storages_table declares it string(100), not an id column
            $table->string('key')->nullable();
            $table->string('value')->nullable();
            $table->timestamps();
        });
    }
}
