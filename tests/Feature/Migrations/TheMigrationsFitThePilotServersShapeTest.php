<?php

namespace Tests\Feature\Migrations;

use App\Services\Migrations\ProgrammeMigrations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsPilotServerSchema;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\BuildsWhatTheMigrationsRelyOn;

/**
 * This programme's migrations, all of them, on the shape the pilot server was found to have (`m:927`): text exchange rates, one currency
 * whose code is the country's, a narrow `delivery_status`. Each goes forward, back and forward again; then the store sells on that database.
 */
class TheMigrationsFitThePilotServersShapeTest extends ApiAddressTestCase
{
    use BuildsPilotServerSchema;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontMoneyWorld;
    use BuildsWhatTheMigrationsRelyOn;

    private const COD = '/api/v1/customer/order/place';

    protected function buildAddressSchema(): void
    {
        $this->resetAddressTestDatabase();
        $this->createLegacyAddressTables();
        $this->createApiStoreTables();
        parent::createOrderPipelineTables();
        $this->giveTheStoresTablesThePilotServersShape();
        Schema::table('order_details', static function (Blueprint $table): void {
            $table->string('discount_type')->nullable();
            $table->unsignedBigInteger('shipping_method_id')->nullable();
        });
        Schema::create('order_details_rewards', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_details_id');
            $table->string('reward_type')->nullable();
            $table->json('reward_details')->nullable();
            $table->decimal('reward_amount', 40, 20)->default(0);
            $table->tinyInteger('reward_delivered')->default(0);
            $table->timestamps();
        });
        $this->addWhatTheMigrationsRelyOn();

        $exitCode = Artisan::call('gcc:migrations:rehearse', ['--connection' => DB::getDefaultConnection(), '--expect-database' => DB::connection()->getDatabaseName(), '--write' => true]);
        $this->assertSame(0, $exitCode, Artisan::output());
    }

    /** The world builders ask for these again: they were made before the migrations ran, with the pilot server's own currencies. */
    protected function createOrderPipelineTables(): void
    {
    }

    public function test_after_all_of_them_the_store_sells_in_saudi_arabia_as_before_and_can_then_serve_two_countries(): void
    {
        $this->assertSame(count(app(ProgrammeMigrations::class)->names()), DB::table('migrations')->where('migration', '>=', ProgrammeMigrations::FIRST)->count());
        $this->assertFalse(config('gcc.storefronts.enabled'), 'the storefronts ship off');

        $this->buildStorefrontCartWorld();
        $this->setSetting('mail_config', json_encode(['status' => 0]));
        $this->setSetting('mail_config_sendgrid', json_encode(['status' => 0]));
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('products')->insert(self::IN_HOUSE_PRODUCT_COLUMNS + ['id' => 9, 'name' => 'Ibuprofen', 'slug' => 'ibuprofen', 'unit_price' => 100, 'current_stock' => 10, 'storefront_country' => 'SA']);
        $today = $this->orderOf(country: null, productId: 9);

        $this->assertSame([125.0, 100.0], [(float) $today->order_amount, (float) DB::table('order_details')->where('order_id', $today->id)->value('price')]);
        $this->assertSame([null, null, null], [$today->storefront_country, $today->currency_code, $today->currency_rate], 'a sale with the storefronts off names no storefront');
        $this->assertSame(9, (int) DB::table('products')->where('id', 9)->value('current_stock'));

        $this->buildSixStorefrontCheckoutWorld();
        $saudi = $this->orderOf(country: 'SA', productId: 1);
        $kuwaiti = $this->orderOf(country: 'KW', productId: 3);

        $this->assertSame(['SA', 125.0], [$saudi->storefront_country, (float) $saudi->order_amount]);
        $this->assertSame(['KW', 'KWD', 55.0], [$kuwaiti->storefront_country, $kuwaiti->currency_code, (float) $kuwaiti->order_amount]);
        $this->assertSame([9, 9], DB::table('products')->whereIn('id', [1, 3])->orderBy('id')->pluck('current_stock')->map(intval(...))->all());
    }

    /** A cash-on-delivery order of a new customer, placed through the API as the app of that country does, or as today's app does when no country is named. */
    private function orderOf(?string $country, int $productId): object
    {
        DB::table('carts')->delete();
        $customer = $this->makeCustomer(['email' => "customer{$productId}@example.com", 'phone' => "+96650000000{$productId}"]);
        $request = fn () => $this->flushHeaders()->asCustomer($customer)->withHeaders($this->storefrontHeader($country));

        $request()->postJson('/api/v1/cart/add', ['id' => $productId, 'quantity' => 1])->assertOk()->assertJsonPath('status', 1);
        DB::table('cart_shippings')->insert(['cart_group_id' => DB::table('carts')->value('cart_group_id'), 'shipping_method_id' => 1, 'shipping_cost' => 25]);
        $request()->getJson(self::COD)->assertOk();

        return DB::table('orders')->where('customer_id', $customer->id)->sole();
    }
}
