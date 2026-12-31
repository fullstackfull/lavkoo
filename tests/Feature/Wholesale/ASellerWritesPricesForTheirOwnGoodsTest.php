<?php

namespace Tests\Feature\Wholesale;

use App\Models\Seller;
use App\Models\WholesaleGroup;
use App\Models\WholesalePrice;
use App\Services\Staff\StaffCountryScope;
use App\Services\Wholesale\WholesaleSettings;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\Wholesale\SellsWholesale;
use Tests\TestCase;

/** Whose goods, whose groups and whose countries: nobody writes a price, or reads one, that is not theirs. */
class ASellerWritesPricesForTheirOwnGoodsTest extends TestCase
{
    use SellsWholesale;

    private const API = '/api/v3/seller/wholesale';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopThatSellsWholesale(bySellers: true);
    }

    public function test_the_app_of_a_seller_writes_reads_and_takes_away_its_own_prices_alone(): void
    {
        $this->price(price: 70);
        $prices = self::API . "/{$this->group->id}/prices";
        $this->of(WholeShop::SHOP_TOKEN)->postJson($prices, ['product_id' => WholeShop::PRODUCT, 'from_quantity' => 5, 'price' => 90])->assertOk()->assertJson(['is_below_cost' => false]);
        $this->of(WholeShop::SHOP_TOKEN)->postJson($prices, ['product_id' => WholeShop::OTHER_PRODUCT, 'from_quantity' => 5, 'price' => 1])->assertNotFound();
        $this->of(WholeShop::SHOP_TOKEN)->postJson($prices, ['product_id' => WholeShop::IN_HOUSE_PRODUCT, 'from_quantity' => 5, 'price' => 1])->assertNotFound();
        $this->of(WholeShop::SHOP_TOKEN)->postJson($prices, ['product_id' => WholeShop::PRODUCT, 'from_quantity' => 0, 'price' => 1])->assertForbidden();

        $mine = WholesalePrice::query()->where('seller_id', WholeShop::SHOP_ID)->sole();
        $this->of(WholeShop::SHOP_TOKEN)->getJson(self::API)->assertOk()->assertJson(['groups' => [['id' => $this->group->id, 'name' => 'Pharmacies', 'prices' => 1]]]);
        $this->of(WholeShop::SHOP_TOKEN)->getJson(self::API . "/{$this->group->id}")->assertOk()->assertJson(['total_size' => 1, 'products' => [['id' => WholeShop::PRODUCT, 'public_price' => 98, 'prices' => [['from_quantity' => 5, 'price' => 90]]]]]);

        $this->of(WholeShop::OTHER_SHOP_TOKEN)->getJson(self::API . "/{$this->group->id}")->assertOk()->assertJson(['total_size' => 0]);
        $this->of(WholeShop::OTHER_SHOP_TOKEN)->deleteJson("$prices/$mine->id")->assertNotFound();
        $this->of(WholeShop::SHOP_TOKEN)->deleteJson("$prices/$mine->id")->assertOk();
        $this->assertSame([WholeShop::IN_HOUSE_PRODUCT], WholesalePrice::query()->pluck('product_id')->all());
    }

    public function test_a_seller_finds_its_own_goods_alone_to_write_a_price_for(): void
    {
        $found = fn (string $token, string $words): array => $this->of($token)->getJson(self::API . '/goods?search=' . urlencode($words))->assertOk()->json('goods');

        $this->assertSame([[WholeShop::PRODUCT, 98]], array_map(static fn (array $one): array => [$one['id'], (int) $one['public_price']], $found(WholeShop::SHOP_TOKEN, 'Lamp')));
        $this->assertSame([WholeShop::OTHER_PRODUCT], array_column($found(WholeShop::OTHER_SHOP_TOKEN, 'Lamp'), 'id'));
        $this->assertSame([], $found(WholeShop::SHOP_TOKEN, 'Lamp ' . WholeShop::IN_HOUSE_PRODUCT));
        $this->assertSame([], $found(WholeShop::SHOP_TOKEN, ''));
        $this->assertIsArray($found(WholeShop::SHOP_TOKEN, 'Lamp')[0]['kinds']);
    }

    public function test_the_seller_centre_shows_and_changes_the_goods_of_its_seller_alone(): void
    {
        $platform = $this->price(price: 70.35);
        $this->seller(WholeShop::SHOP_ID)->get(route('vendor.wholesale.index'))->assertOk()->assertSee('Pharmacies');
        $this->seller(WholeShop::SHOP_ID)->post(route('vendor.wholesale.store', $this->group->id), ['product_id' => WholeShop::PRODUCT, 'from_quantity' => 10, 'price' => 81.25])->assertSessionHasNoErrors();
        $this->seller(WholeShop::SHOP_ID)->post(route('vendor.wholesale.store', $this->group->id), ['product_id' => WholeShop::OTHER_PRODUCT, 'from_quantity' => 10, 'price' => 2]);
        $this->seller(WholeShop::SHOP_ID)->delete(route('vendor.wholesale.delete', [$this->group->id, $platform->id]))->assertNotFound();
        $this->assertSame([70.35, 81.25], WholesalePrice::query()->orderBy('id')->pluck('price')->map(static fn ($price): float => (float) $price)->all());
        $this->seller(WholeShop::SHOP_ID)->get(route('vendor.wholesale.show', $this->group->id))->assertOk()->assertSee("Lamp " . WholeShop::PRODUCT)->assertDontSee('Lamp ' . WholeShop::IN_HOUSE_PRODUCT);
        $this->seller(WholeShop::OTHER_SHOP_ID)->get(route('vendor.wholesale.show', $this->group->id))->assertOk()->assertDontSee('Lamp ' . WholeShop::PRODUCT);
    }

    public function test_without_the_second_switch_no_door_of_a_seller_is_there_and_no_price_of_theirs_counts(): void
    {
        $this->price(price: 60, productId: WholeShop::PRODUCT, sellerId: WholeShop::SHOP_ID);
        $this->switch(settings: [WholesaleSettings::BY_SELLERS => false]);
        $this->of(WholeShop::SHOP_TOKEN)->getJson(self::API)->assertNotFound();
        $this->seller(WholeShop::SHOP_ID)->get(route('vendor.wholesale.index'))->assertNotFound();
        $this->seller(WholeShop::SHOP_ID)->get(route('vendor.dashboard.index'))->assertOk()->assertDontSee(route('vendor.wholesale.index'));

        $this->flushHeaders();
        $this->signInAsMember();
        $this->forgetWhoBuys();
        $this->assertArrayNotHasKey('wholesale', $this->getJson('/api/v1/products/details/lamp-' . WholeShop::PRODUCT . '?guest_id=' . WholeShop::GUEST_ID)->assertOk()->json());
    }

    public function test_an_employee_of_one_country_neither_sees_nor_changes_the_groups_of_another(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.staff.country_scopes' => true]);
        $countries = array_keys(config('gcc.storefronts.countries'));
        [$here, $there] = [WholesaleGroup::query()->create(['name' => 'Northern salons', 'is_active' => true, 'storefront_country' => $countries[0]]), WholesaleGroup::query()->create(['name' => 'Southern salons', 'is_active' => true, 'storefront_country' => $countries[1]])];
        $id = $this->employeeOf(country: $countries[0]);

        $this->asAdmin($id)->get(route('admin.wholesale.index'))->assertOk()->assertSee('Northern salons')->assertDontSee('Southern salons');
        $this->asAdmin($id)->get(route('admin.wholesale.groups.show', $here->id))->assertOk();
        $this->asAdmin($id)->get(route('admin.wholesale.groups.show', $there->id))->assertNotFound();
        $this->asAdmin($id)->post(route('admin.wholesale.groups.update', $there->id), ['name' => 'Mine'])->assertNotFound();
        $this->asAdmin($id)->delete(route('admin.wholesale.groups.delete', $there->id))->assertNotFound();
        $this->asAdmin($id)->post(route('admin.wholesale.groups.store'), ['name' => 'New', 'storefront_country' => $countries[1]]);
        $this->assertSame(['Northern salons', 'Pharmacies', 'Southern salons'], WholesaleGroup::query()->withoutGlobalScopes()->orderBy('name')->pluck('name')->all());

        $this->enter(group: $there);
        $this->asAdmin($id)->post(route('admin.wholesale.members.store', $here->id), ['customer_id' => WholeShop::CUSTOMER_ID]);
        $this->assertSame($there->id, (int) DB::table('wholesale_members')->value('group_id'), 'nobody is taken out of a group of another country');
    }

    public function test_an_employee_of_one_country_neither_finds_nor_prices_the_goods_of_another(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.staff.country_scopes' => true]);
        $countries = array_keys(config('gcc.storefronts.countries'));
        $group = WholesaleGroup::query()->create(['name' => 'Northern salons', 'is_active' => true, 'storefront_country' => $countries[0]]);
        $id = $this->employeeOf(country: $countries[0]);
        $sees = fn (string $country): array => [
            DB::table('products')->where('id', WholeShop::IN_HOUSE_PRODUCT)->update(['storefront_country' => $country]),
            array_column($this->asAdmin($id)->get(route('admin.wholesale.prices.find', ['q' => 'Lamp']))->assertOk()->json('goods'), 'id'),
        ][1];

        $this->assertSame([WholeShop::IN_HOUSE_PRODUCT], $sees($countries[0]));
        $this->assertSame([], $sees($countries[1]));
        $this->asAdmin($id)->post(route('admin.wholesale.prices.store', $group->id), ['product_id' => WholeShop::IN_HOUSE_PRODUCT, 'from_quantity' => 1, 'price' => 50]);
        $this->assertSame(0, WholesalePrice::query()->count());

        $this->price(price: 60, group: $group);
        $this->asAdmin($id)->get(route('admin.wholesale.groups.show', $group->id))->assertOk()->assertDontSee('Lamp ' . WholeShop::IN_HOUSE_PRODUCT);
    }

    private function of(string $token): self
    {
        return $this->withToken($token);
    }

    private function seller(int $id): self
    {
        return $this->flushHeaders()->actingAs(Seller::query()->findOrFail($id), 'seller');
    }

    private function employeeOf(string $country): int
    {
        $role = (int) DB::table('admin_roles')->max('id') + 1;
        DB::table('admin_roles')->insert(['id' => $role, 'name' => "Role $role", 'module_access' => json_encode(['wholesale']), 'status' => 1]);
        $id = (int) DB::table('admins')->max('id') + 1;
        DB::table('admins')->insert(['id' => $id, 'admin_role_id' => $role, 'email' => "employee$id@example.com"] + (array) DB::table('admins')->find(1));
        DB::table(StaffCountryScope::TABLE)->insert(['admin_id' => $id, 'country' => $country, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }
}
