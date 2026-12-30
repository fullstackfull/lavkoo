<?php

namespace Tests\Feature\Shipping;

use App\Models\Admin;
use App\Models\Order;
use App\Services\DeliverySyria\DeliverySyriaConfigService;
use App\Services\DeliverySyria\ParcelOfAnOrder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** A fresh shop chooses in the panel which of its methods the courier Delivery Syria carries; a shop whose table has the column keeps what stands in it. */
final class AMethodSaysWhichCourierCarriesItTest extends TestCase
{
    use OpensTheWholeShop;

    private const PAGE = 'admin.business-settings.shipping-method.';

    private Migration $migration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        View::share('errors', new ViewErrorBag());
        $this->migration = require database_path('migrations/2027_03_31_100400_a_shipping_method_can_name_its_courier.php');
        if (Schema::hasColumn('shipping_methods', 'name')) {
            Schema::table('shipping_methods', static fn (Blueprint $table) => $table->dropColumn('name'));
        }
        DB::table('shipping_methods')->delete();
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'status' => 1, 'name' => 'Owner']), 'admin')->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function theShopWorksWithTheCourier(bool $does = true): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => DeliverySyriaConfigService::SETTING_KEY], ['value' => json_encode([
            'status' => (int) $does, 'base_url' => 'https://delivery-syria.test', 'platform' => 'a shop', 'secret_token' => Crypt::encryptString('a-secret-token'),
        ])]);
        Cache::flush();
    }

    private function save(array $answers, ?int $id = null): void
    {
        $this->post($id === null ? route(self::PAGE . 'index') : route(self::PAGE . 'update', [$id]), $answers + ['title' => 'By road', 'duration' => '2 to 3 days', 'cost' => 5])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    private function isCarriedByTheCourier(int $methodId): bool
    {
        $order = (new Order())->forceFill(['id' => 5, 'shipping_method_id' => $methodId, 'shipping_address_data' => (object) ['city' => 'Homs']]);

        return app(ParcelOfAnOrder::class)->methodOf(order: $order) !== null;
    }

    public function test_a_fresh_shop_chooses_the_courier_for_a_method_and_takes_it_back(): void
    {
        $this->theShopWorksWithTheCourier();
        $this->assertStringNotContainsString('name="carried_by"', (string) $this->get(route(self::PAGE . 'index'))->assertOk()->getContent(), 'nothing is asked that could not be kept');

        $this->migration->up();
        $this->assertStringContainsString('name="carried_by"', (string) $this->get(route(self::PAGE . 'index'))->assertOk()->getContent());

        $this->save(['carried_by' => 'delivery_syria']);
        $id = (int) DB::table('shipping_methods')->value('id');
        $this->assertTrue($this->isCarriedByTheCourier(methodId: $id));
        $this->assertMatchesRegularExpression('/value="delivery_syria"\s+selected/', (string) $this->get(route(self::PAGE . 'update', [$id]))->assertOk()->getContent());

        $this->save(['title' => 'Another name'], id: $id);
        $this->assertTrue($this->isCarriedByTheCourier(methodId: $id), 'a form that did not ask changes nothing');

        $this->save(['title' => 'Another name', 'carried_by' => ''], id: $id);
        $this->assertFalse($this->isCarriedByTheCourier(methodId: $id));
    }

    public function test_a_shop_without_the_courier_is_not_asked(): void
    {
        $this->migration->up();
        $this->theShopWorksWithTheCourier(does: false);

        $this->assertStringNotContainsString('name="carried_by"', (string) $this->get(route(self::PAGE . 'index'))->assertOk()->getContent());
    }

    public function test_a_table_that_has_the_column_keeps_it_and_what_stands_in_it(): void
    {
        Schema::table('shipping_methods', static fn (Blueprint $table) => $table->string('name', 60)->nullable());
        $this->theShopWorksWithTheCourier();
        $id = DB::table('shipping_methods')->insertGetId(['creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Old', 'name' => 'DeliverySyria', 'cost' => 1, 'duration' => '1', 'status' => 1]);
        $other = DB::table('shipping_methods')->insertGetId(['creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Other', 'name' => 'something else', 'cost' => 1, 'duration' => '1', 'status' => 1]);

        $this->migration->up();
        $this->migration->up();
        $this->save(['title' => 'Other', 'carried_by' => ''], id: $other);
        $this->migration->down();

        $this->assertSame(['DeliverySyria', 'something else'], DB::table('shipping_methods')->orderBy('id')->pluck('name')->all());
        $this->assertTrue($this->isCarriedByTheCourier(methodId: $id));
    }

    public function test_the_column_goes_again_where_it_was_made_here_and_names_nobody(): void
    {
        $this->migration->up();
        $this->assertTrue(Schema::hasColumn('shipping_methods', 'name'));

        $this->migration->down();

        $this->assertFalse(Schema::hasColumn('shipping_methods', 'name'));
    }
}
