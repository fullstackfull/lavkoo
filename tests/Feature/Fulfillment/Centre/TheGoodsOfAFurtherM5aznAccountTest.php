<?php

namespace Tests\Feature\Fulfillment\Centre;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderCatalogItem;
use App\Services\Fulfillment\Centre\LogisticsRight;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\ProviderAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Fulfillment\M5aznAccountsTestCase;
use Tests\Support\BuildsAdminEmployees;
use Tests\Support\Fulfillment\OpensPanelPages;

/** Two accounts of one branch for two shops: each has its own list, its own way into the shop and its own checked map. */
class TheGoodsOfAFurtherM5aznAccountTest extends M5aznAccountsTestCase
{
    use BuildsAdminEmployees;
    use OpensPanelPages;

    private ProviderAccount $ours;

    private ProviderAccount $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePanel();
        $this->withoutImageDownloads();
        $settings = ['product_sync_enabled' => true, 'import_enabled' => true, 'default_category_id' => 5] + $this->verifiedCatalogue();
        $this->ours = $this->openFurther('SA', 'riyadh', 'SAR', 'SA', $settings);
        $this->theirs = $this->openFurther('SA', 'kuwait', 'SAR', 'KW', $settings);
        $this->allow($this->ours, CarrierOperation::ReadCatalogue, OperationMode::ReadOnly);
        Http::fake(['*/api/v1/auth/login' => $this->loginResponse(), '*/api/v1/seller/myproductlist*' => Http::sequence()
            ->push(['data' => [['name' => 'Ours'] + $this->catalogFixture()[0]]])->push(['data' => []])->whenEmpty(Http::response(['data' => []]))]);
    }

    public function test_its_list_is_read_and_taken_into_its_own_shop_and_another_account_sees_none_of_it(): void
    {
        $this->get($this->at($this->ours))->assertOk()->assertSee(translate('no_m5azn_products_yet'));
        Http::assertNothingSent();

        $this->post($this->at($this->ours, '.read', ['products']))->assertRedirect();
        $this->assertSame([$this->ours->id], ProviderCatalogItem::pluck('account_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all());
        $this->assertSame('SA', DB::table('products')->value('storefront_country'));
        $this->get($this->at($this->ours))->assertOk()->assertSee('Ours');
        $this->get($this->at($this->theirs))->assertOk()->assertDontSee('Ours');

        $item = ProviderCatalogItem::query()->value('id');
        $this->post($this->at($this->theirs, '.take', [$item]))->assertNotFound();
        $this->post($this->at($this->ours, '.take', [$item]))->assertRedirect();
        $this->post($this->at($this->theirs, '.take-all'))->assertRedirect();
        $this->assertSame(1, DB::table('products')->count());
    }

    public function test_the_ways_are_saved_for_this_account_alone_and_ask_nobody(): void
    {
        $this->post($this->at($this->ours, '.ways.save'), ['product_sync_enabled' => 1, 'price_policy' => 'supplier_retail', 'min_margin_percent' => 12, 'catalog_product_type' => 'local'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame([true, false, 'supplier_retail', 12], [$this->configUnder($this->ours)->bool('product_sync_enabled'), $this->configUnder($this->ours)->bool('import_enabled'), $this->configUnder($this->ours)->string('price_policy'), $this->configUnder($this->ours)->int('min_margin_percent')]);
        $this->assertTrue($this->configUnder($this->theirs)->bool('import_enabled'));
        $this->assertNotSame([], $this->configUnder($this->ours)->get('field_maps', []));
        $this->assertNotNull($this->configUnder($this->ours)->secret('email'));
        $this->get($this->at($this->ours, '.ways'))->assertOk()->assertSee(translate('field_maps'))->assertDontSee('seller-riyadh@example.test');
        $this->get($this->at($this->ours))->assertOk()->assertSee(translate('taking_goods_in_is_switched_off'));
        Http::assertNothingSent();
    }

    public function test_a_map_is_checked_against_a_fresh_answer_of_this_account(): void
    {
        $this->postJson($this->at($this->ours, '.maps.sample', ['catalog']))->assertOk()->assertJsonPath('ok', true);
        $this->post($this->at($this->ours, '.maps.save', ['catalog']), ['paths' => ['id' => 'no_such_place'], 'items_path' => 'data'])->assertRedirect();

        $this->assertFalse(app(FieldMapStore::class)->forAccount($this->ours)->get(ProviderCode::M5azn, 'catalog')->verified);
        $this->assertTrue(app(FieldMapStore::class)->forAccount($this->theirs)->get(ProviderCode::M5azn, 'catalog')->verified);
        $this->post($this->at($this->ours, '.maps.save', ['nothing_of_the_kind']))->assertNotFound();
        $this->get($this->at($this->ours))->assertOk()->assertSee(translate('its_answer_was_not_checked_yet'));
    }

    public function test_who_may_not_change_accounts_reads_and_presses_nothing(): void
    {
        $this->actingAs($this->employeeHolding(['3rd_party_setup', LogisticsRight::Book->value]), 'admin');

        $this->get($this->at($this->ours))->assertOk()->assertDontSee('"' . $this->at($this->ours, '.read', ['products']) . '"', false);
        $this->get($this->at($this->ours, '.ways'))->assertOk()->assertDontSee('data-field-map-sample', false);
        $this->post($this->at($this->ours, '.read', ['products']))->assertRedirect(route('admin.fulfillment-providers.index'));
        $this->assertSame(0, ProviderCatalogItem::count());
    }

    /** @param list<int|string> $more */
    private function at(ProviderAccount $account, string $step = '', array $more = []): string
    {
        return route('admin.fulfillment-providers.who-ships.goods' . $step, ['m5azn', $account->id, ...$more]);
    }

    /** @return array{field_maps: array<string, mixed>} the catalogue's map as a person verified it, to start an account with */
    private function verifiedCatalogue(): array
    {
        $this->verifyMap('catalog', $this->catalogPaths(), $this->catalogFixture());

        return ['field_maps' => app(ProviderConnectionManager::class)->config(ProviderCode::M5azn)->get('field_maps')];
    }
}
