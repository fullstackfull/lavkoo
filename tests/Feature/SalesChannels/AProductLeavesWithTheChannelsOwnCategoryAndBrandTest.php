<?php

namespace Tests\Feature\SalesChannels;

use App\Http\Controllers\Admin\SalesChannels\Support\ListingLabels;
use App\Models\ChannelListingDraft;
use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Listings\ChannelProductTypes;
use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use App\Services\SalesChannels\Listings\ListingDraftService;
use App\Services\SalesChannels\Listings\ListingOutcome;
use App\Services\SalesChannels\Listings\ListingPublisher;
use App\Services\SalesChannels\Noon\NoonConnector;
use App\Services\SalesChannels\Support\ChannelOperations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStockPools;

/**
 * One product of ours, put on each channel in two markets, leaves with the category and the brand THAT channel uses in THAT market (H2-08, H2-09, H2-10).
 *
 * What is read here is the request that leaves and not the draft, because the two disagreed: at Trendyol the chosen category stayed on the draft and never left, and a brand an
 * operator had recorded was used to judge the draft and then dropped. The type itself is chosen from the list the channel gave, so the screens are driven too.
 */
class AProductLeavesWithTheChannelsOwnCategoryAndBrandTest extends AdminSalesChannelsTestCase
{
    use BuildsStockPools;

    private const PRODUCT = 70;
    private const HEALTH = 5;
    private const VITAMINS = 7;
    private const EFFERVESCENT = 9;
    private const BRAND = 3;

    private const SP = 'https://sellingpartnerapi-eu.amazon.com';
    private const NOON = 'https://noon-api-gateway.noon.partners';

    /** What the channel holds and requires, changed by a test before it asks: the first fake that matches wins, so an answer is state and not a second fake. */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        (require database_path('migrations/2027_02_03_100000_create_channel_taxonomy_mappings_table.php'))->up();
        if (!Schema::hasTable('brands')) {
            Schema::create('brands', static function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
            });
        }
        DB::table('brands')->insert(['id' => self::BRAND, 'name' => 'Acme']);
        DB::table('categories')->insert([
            ['id' => self::HEALTH, 'name' => 'Health', 'parent_id' => 0, 'position' => 0],
            ['id' => self::VITAMINS, 'name' => 'Vitamins', 'parent_id' => self::HEALTH, 'position' => 1],
            ['id' => self::EFFERVESCENT, 'name' => 'Effervescent', 'parent_id' => self::VITAMINS, 'position' => 2],
        ]);
        $this->storeProduct(self::PRODUCT, provider: null);
        DB::table('products')->where('id', self::PRODUCT)->update([
            'details' => '<p>Vitamin C, 500mg, 60 tablets.</p>',
            'category_ids' => json_encode([['id' => (string) self::HEALTH, 'position' => 1], ['id' => (string) self::VITAMINS, 'position' => 2]]),
            'thumbnail' => 'https://cdn.pharmacyksa.sa/thumb.png',
            'images' => json_encode([['image_name' => 'https://cdn.pharmacyksa.sa/front.png', 'storage' => 'public']]),
            'brand_id' => self::BRAND,
            'barcode' => '6281000000017',
        ]);
        config([
            'gcc.sales_channels.taxonomy_mapping.enabled' => true,
            'sales_channels.external_writes_enabled' => true,
            'sales_channels.listing.publish_enabled' => true,
        ]);
        app(ChannelTaxonomyMap::class)->forget();
        $this->theChannelsAnswer();
    }

    // ---- what leaves ---------------------------------------------------------------------------------------------

    /** @return array<string, array{string, string, string}> channel, the second market, and where the category stands in the request */
    public static function channels(): array
    {
        return ['Trendyol' => ['trendyol', 'KW', 'items.0.categoryId'], 'noon' => ['noon', 'AE', 'category'], 'Amazon' => ['amazon', 'AE', 'productType']];
    }

    #[DataProvider('channels')]
    public function test_the_category_recorded_for_each_market_is_the_one_that_leaves(string $channel, string $otherMarket, string $place): void
    {
        $this->recordTheType($channel, 'SA', self::VITAMINS, '4101');
        $this->recordTheType($channel, $otherMarket, self::VITAMINS, '9202');

        $this->assertSame('4101', (string) data_get($this->whatLeaves($this->accountIn($channel, 'SA'), ['brand' => 'Acme']), $place));
        $this->assertSame('9202', (string) data_get($this->whatLeaves($this->accountIn($channel, $otherMarket), ['brand' => 'Acme']), $place));
    }

    /** @return array<string, array{string, string, string}> channel, the second market, and where the brand stands in the request */
    public static function brands(): array
    {
        return ['Trendyol' => ['trendyol', 'KW', 'items.0.brandId'], 'noon' => ['noon', 'AE', 'brand'], 'Amazon' => ['amazon', 'AE', 'attributes.brand']];
    }

    #[DataProvider('brands')]
    public function test_the_brand_recorded_for_each_market_is_the_one_that_leaves(string $channel, string $otherMarket, string $place): void
    {
        $this->recordTheType($channel, ChannelTaxonomyMap::EVERY_MARKET, self::VITAMINS, '4101');
        $this->record($channel, 'SA', ChannelTaxonomyMap::BRAND, self::BRAND, '7001');
        $this->record($channel, $otherMarket, ChannelTaxonomyMap::BRAND, self::BRAND, '7002');

        $this->assertSame('7001', $this->plain(data_get($this->whatLeaves($this->accountIn($channel, 'SA')), $place)));
        $this->assertSame('7002', $this->plain(data_get($this->whatLeaves($this->accountIn($channel, $otherMarket)), $place)));
    }

    public function test_a_brand_recorded_after_the_check_found_it_missing_is_used_by_the_next_check(): void
    {
        $this->answers['trendyol_required'] = ['Renk', 'brandId'];
        $this->recordTheType('trendyol', 'SA', self::VITAMINS, '4101');
        $account = $this->accountIn('trendyol', 'SA');
        $draft = $this->drafts()->draftFor($account, self::PRODUCT, payload: ['Renk' => 'Mavi']);
        $this->drafts()->validate($draft);
        $this->assertContains('brandId', $draft->refresh()->problems);

        $this->record('trendyol', 'SA', ChannelTaxonomyMap::BRAND, self::BRAND, '7001');

        $this->assertSame(ListingOutcome::VALIDATED, $this->drafts()->validate($draft)->state);
        $this->assertSame('7001', (string) $draft->refresh()->payload['brandId'], 'the brand is kept on the draft, which is what a send reads');
    }

    public function test_a_brand_a_person_wrote_is_not_replaced_by_the_recorded_one(): void
    {
        $this->recordTheType('noon', 'SA', self::VITAMINS, '4101');
        $this->record('noon', 'SA', ChannelTaxonomyMap::BRAND, self::BRAND, 'Recorded');

        $this->assertSame('Typed', data_get($this->whatLeaves($this->accountIn('noon', 'SA'), ['brand' => 'Typed']), 'brand'));
    }

    public function test_a_category_typed_as_a_field_does_not_replace_the_chosen_one(): void
    {
        $this->recordTheType('trendyol', 'SA', self::VITAMINS, '4101');

        $this->assertSame(4101, data_get($this->whatLeaves($this->accountIn('trendyol', 'SA'), ['categoryId' => '1', 'CATEGORYID' => '2']), 'items.0.categoryId'));
        $this->assertArrayNotHasKey('categoryId', ChannelListingDraft::query()->firstOrFail()->payload);
    }

    public function test_a_category_an_old_draft_holds_as_a_field_does_not_leave_either(): void
    {
        $account = $this->accountIn('trendyol', 'SA');
        $draft = $this->drafts()->draftFor($account, self::PRODUCT, productType: '4101', payload: ['Renk' => 'Mavi']);
        $draft->forceFill(['payload' => $draft->payload + ['categoryId' => '1']])->save();
        $this->drafts()->validate($draft);

        app(ListingPublisher::class)->publish($draft->refresh(), 1);

        $this->assertSame(4101, data_get($this->theWrite('trendyol'), 'items.0.categoryId'));
    }

    // ---- which of our categories answers ------------------------------------------------------------------------------

    public function test_the_deepest_of_a_products_categories_that_has_an_answer_gives_the_type(): void
    {
        $account = $this->accountIn('trendyol', 'SA');
        $this->recordTheType('trendyol', 'SA', self::HEALTH, '1000');
        $this->assertSame('1000', $this->typeOfANewDraft($account), 'the main category answers while nothing deeper does');

        $this->recordTheType('trendyol', 'SA', self::VITAMINS, '2000');
        $this->assertSame('2000', $this->typeOfANewDraft($account));

        $this->recordTheType('trendyol', 'SA', self::EFFERVESCENT, '3000');
        $this->theProductIsIn([['id' => (string) self::HEALTH, 'position' => 1], ['id' => (string) self::VITAMINS, 'position' => 2], ['id' => (string) self::EFFERVESCENT, 'position' => 3]]);
        $this->assertSame('3000', $this->typeOfANewDraft($account));

        $this->theProductIsIn([(string) self::HEALTH, (string) self::VITAMINS]);
        $this->assertSame('2000', $this->typeOfANewDraft($account), 'a list without levels runs from the main category down');
    }

    // ---- what the channel requires, read back -------------------------------------------------------------------------

    public function test_a_second_check_asks_for_the_same_things_as_the_first(): void
    {
        $account = $this->accountIn('trendyol', 'SA');
        $draft = $this->drafts()->draftFor($account, self::PRODUCT, productType: '4101', payload: ['Renk' => 'Mavi']);
        $this->drafts()->validate($draft);
        $draft->refresh()->forceFill(['payload' => array_diff_key($draft->payload, ['images' => 1])])->save();

        $this->drafts()->validate($draft);

        $this->assertNotEmpty($draft->refresh()->payload['images'] ?? [], 'Trendyol asks for a picture of every product, on the second check as on the first');
        $this->assertCount(1, $this->sentTo('/attributes'), 'and what it requires was not asked again');
    }

    // ---- the channel's own list ---------------------------------------------------------------------------------------

    #[DataProvider('channels')]
    public function test_the_channels_list_is_read_by_a_person_and_offered_on_both_screens(string $channel, string $otherMarket, string $place): void
    {
        $account = $this->accountIn($channel, 'SA');
        $this->get(route('admin.sales-channels.taxonomy.index'))->assertOk()->assertSee(translate('the_channels_product_types_were_never_read'))->assertDontSee('id="taxonomy-remote-type"', false);
        Http::assertNothingSent();

        $this->post(route('admin.sales-channels.accounts.product-types', $account))->assertRedirect();
        $this->assertToastContains(translate('channel_product_types_read'));
        $this->get(route('admin.sales-channels.taxonomy.index'))->assertOk()
            ->assertSee('id="taxonomy-remote-type"', false)->assertSee('<option value="4101"', false)->assertSee($channel === 'noon' ? '4101' : 'Vitamins');

        $this->get(route('admin.sales-channels.listings.show', self::PRODUCT))->assertOk()
            ->assertSee('id="product-type-' . $account->id . '" name="product_type"', false)->assertSee('<option value="4101"', false);
    }

    public function test_only_the_last_level_of_trendyols_tree_is_offered_and_it_is_named_by_its_path(): void
    {
        $list = app(ChannelProductTypes::class)->read($this->accountIn('trendyol', 'SA'));

        $this->assertSame([4101 => 'Health > Vitamins', 9202 => 'Health > Vitamins 2', 7 => 'Toys'], $list->types);
    }

    public function test_a_type_that_is_not_on_a_list_that_was_read_is_refused_on_both_screens_and_by_the_check(): void
    {
        $account = $this->accountIn('trendyol', 'SA');
        $typedBefore = $this->drafts()->draftFor($account, self::PRODUCT, productType: '555', payload: ['Renk' => 'Mavi']);
        app(ChannelProductTypes::class)->read($account);

        $this->post(route('admin.sales-channels.taxonomy.store'), $this->mapping(['remote_id' => '555']))->assertSessionHasErrors('remote_id', null, 'taxonomy');
        $this->assertSame(0, DB::table(ChannelTaxonomyMap::TABLE)->count());

        $this->post(route('admin.sales-channels.listings.draft', [self::PRODUCT, $account]), ['product_type' => '555'])->assertSessionHasErrors('product_type', null, 'draft_' . $account->id);

        $outcome = $this->drafts()->validate($typedBefore);
        $this->assertSame([ListingDraftService::TYPE_NOT_ON_THE_LIST, ['product_type']], [$outcome->reason, $typedBefore->refresh()->problems]);
        $this->assertTrue(app(ListingLabels::class)->knows(ListingDraftService::TYPE_NOT_ON_THE_LIST));
        $this->assertCount(0, $this->sentTo('/attributes'), 'a type the channel does not have is not asked about');
    }

    public function test_a_chosen_type_is_recorded_with_the_channels_own_name_for_it(): void
    {
        app(ChannelProductTypes::class)->read($this->accountIn('trendyol', 'SA'));

        $this->post(route('admin.sales-channels.taxonomy.store'), $this->mapping(['remote_type' => '4101', 'remote_id' => '']))->assertSessionHasNoErrors();

        $this->assertSame(['4101', 'Health > Vitamins'], array_values((array) DB::table(ChannelTaxonomyMap::TABLE)->first(['remote_id', 'remote_label'])));
    }

    public function test_a_list_read_in_one_market_does_not_judge_a_mapping_of_another(): void
    {
        app(ChannelProductTypes::class)->read($this->accountIn('trendyol', 'SA'));

        $this->post(route('admin.sales-channels.taxonomy.store'), $this->mapping(['market' => 'KW', 'remote_id' => '555']))->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table(ChannelTaxonomyMap::TABLE)->where('market', 'KW')->count());
    }

    public function test_a_channel_that_cannot_be_asked_leaves_the_last_list_with_its_age(): void
    {
        $account = $this->accountIn('trendyol', 'SA');
        $this->travelTo('2026-11-12 09:00:00');
        app(ChannelProductTypes::class)->read($account);
        $this->travelTo('2026-12-01 10:00:00');

        foreach (['refused' => Http::response('', 503), 'an answer of another shape' => Http::response(['data' => []])] as $why => $answer) {
            $this->answers['trendyol_categories'] = $answer;
            $this->forgetToasts();
            $this->post(route('admin.sales-channels.accounts.product-types', $account))->assertRedirect();
            $this->assertToastContains(translate('channel_product_types_could_not_be_read'), $why);
        }

        $this->get(route('admin.sales-channels.taxonomy.index'))->assertOk()->assertSee('2026-11-12 09:00')->assertSee('Health &gt; Vitamins', false);
    }

    public function test_without_the_switch_no_list_is_read_shown_or_asked_for(): void
    {
        $account = $this->accountIn('trendyol', 'SA');
        app(ChannelProductTypes::class)->read($account);
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => false]);
        app(ChannelTaxonomyMap::class)->forget();

        $this->post(route('admin.sales-channels.accounts.product-types', $account))->assertNotFound();
        $this->get(route('admin.sales-channels.taxonomy.index'))->assertOk()->assertDontSee('id="taxonomy-remote-type"', false)->assertDontSee(translate('the_channels_own_product_types'));
        $this->get(route('admin.sales-channels.listings.show', self::PRODUCT))->assertOk()->assertSee('<input class="form-control form-control-sm" id="product-type-', false);
        $this->assertNull(app(ChannelProductTypes::class)->ofAccount($account));
    }

    // ---- our own ids ------------------------------------------------------------------------------------------------

    public function test_an_id_that_names_none_of_our_categories_or_brands_is_refused(): void
    {
        foreach ([ChannelTaxonomyMap::PRODUCT_TYPE, ChannelTaxonomyMap::BRAND] as $kind) {
            $this->post(route('admin.sales-channels.taxonomy.store'), $this->mapping(['kind' => $kind, 'local_id' => '404']))->assertSessionHasErrors('local_id', null, 'taxonomy');
        }
        $this->post(route('admin.sales-channels.taxonomy.store'), $this->mapping(['kind' => ChannelTaxonomyMap::BRAND, 'local_id' => (string) self::BRAND, 'remote_id' => '', 'remote_type' => '4101']))
            ->assertSessionHasErrors('remote_id', null, 'taxonomy');

        $this->assertSame(0, DB::table(ChannelTaxonomyMap::TABLE)->count());
    }

    public function test_the_person_is_told_that_a_type_typed_as_a_field_was_not_kept(): void
    {
        $account = $this->accountIn('trendyol', 'SA');

        $this->post(route('admin.sales-channels.listings.draft', [self::PRODUCT, $account]), [
            'product_type' => '4101', 'fields' => [['name' => 'categoryId', 'value' => '1']],
        ])->assertRedirect();

        $this->assertToastContains(translate('the_product_type_is_chosen_in_its_own_place'));
        $this->assertArrayNotHasKey('categoryId', ChannelListingDraft::query()->firstOrFail()->payload);
    }

    // ---- helpers -----------------------------------------------------------------------------------------------------

    private function drafts(): ListingDraftService
    {
        return app(ListingDraftService::class);
    }

    private function accountIn(string $channel, string $market): SalesChannelAccount
    {
        $account = match ($channel) {
            'trendyol' => $this->trendyolAccount(sellerId: '1000' . crc32($market)),
            'noon' => $this->noonAccount(partnerCode: 'partner-' . $market),
            'amazon' => SalesChannelAccount::query()->where('channel', 'amazon')->first()?->replicate() ?? $this->amazonAccount(),
        };
        $setting = match ($channel) {
            'trendyol' => ['storefront_code' => $market],
            'noon' => ['country_code' => strtolower($market)],
            'amazon' => ['marketplace_ids' => [['SA' => 'A17E79C6D8DWNP', 'AE' => 'A2VIGQ35RCS4UG'][$market]]],
        };
        $account->forceFill([
            'storefront_country' => $market,
            'marketplace_ids' => $setting['marketplace_ids'] ?? $account->marketplace_ids,
            'settings' => array_merge((array) $account->settings, $setting),
            'capability_approvals' => ((array) $account->capability_approvals) + [ChannelOperations::SCOPE_PRODUCT_WRITES => ['by' => 1]],
        ])->save();

        return $account->fresh();
    }

    /**
     * Makes the draft, checks it, sends it, and answers with the body of the one write that left.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function whatLeaves(SalesChannelAccount $account, array $payload = []): array
    {
        $this->theChannelsAnswer();
        $draft = $this->drafts()->draftFor($account, self::PRODUCT, payload: $payload + ['Renk' => 'Mavi', 'item_name' => 'Vitamin C', 'images' => [['url' => 'https://cdn.pharmacyksa.sa/front.png']]]);
        $checked = $this->drafts()->validate($draft);
        $this->assertSame(ListingOutcome::VALIDATED, $checked->state, $checked->reason . ' ' . json_encode($draft->refresh()->problems));

        if ($account->channel === 'noon') {
            // noon has no question that answers "do you hold this SKU", so the publisher makes no first item there (docs/sales-channels/api-reference.md). The connector's own
            // create is what is read, with the draft as the check left it.
            app(NoonConnector::class)->createListing($account, $draft->refresh(), array_diff_key($draft->payload, ['sku' => 1]));

            return $this->theWrite('noon');
        }
        $sent = app(ListingPublisher::class)->publish($draft->refresh(), 1);
        $this->assertNotSame(ListingOutcome::REFUSED, $sent->state, (string) $sent->reason);

        return $this->theWrite((string) $account->channel);
    }

    /** @return array<string, mixed> */
    private function theWrite(string $channel): array
    {
        $writes = Http::recorded(static fn (Request $request): bool => match ($channel) {
            'trendyol' => $request->method() === 'POST' && str_contains($request->url(), '/products'),
            'noon' => str_contains($request->url(), '/content/v1/product/upsert'),
            'amazon' => $request->method() === 'PUT',
        })->values();
        $this->assertCount(1, $writes, 'one write leaves for one product');

        return $writes[0][0]->data();
    }

    private function plain(mixed $value): string
    {
        return is_array($value) ? (string) ($value[0]['value'] ?? '') : (string) $value;
    }

    private function typeOfANewDraft(SalesChannelAccount $account): ?string
    {
        ChannelListingDraft::query()->delete();

        return $this->drafts()->draftFor($account, self::PRODUCT)->product_type;
    }

    /** @param list<mixed> $categories */
    private function theProductIsIn(array $categories): void
    {
        DB::table('products')->where('id', self::PRODUCT)->update(['category_ids' => json_encode($categories)]);
    }

    private function recordTheType(string $channel, string $market, int $category, string $remoteId): void
    {
        $this->record($channel, $market, ChannelTaxonomyMap::PRODUCT_TYPE, $category, $remoteId);
    }

    private function record(string $channel, string $market, string $kind, int $localId, string $remoteId): void
    {
        DB::table(ChannelTaxonomyMap::TABLE)->insert([
            'channel' => $channel, 'market' => $market, 'kind' => $kind, 'local_id' => (string) $localId, 'remote_id' => $remoteId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(ChannelTaxonomyMap::class)->forget();
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function mapping(array $overrides = []): array
    {
        return $overrides + ['channel' => 'trendyol', 'kind' => ChannelTaxonomyMap::PRODUCT_TYPE, 'market' => 'SA', 'local_id' => (string) self::VITAMINS, 'remote_id' => '4101'];
    }

    /** @return list<Request> */
    private function sentTo(string $needle): array
    {
        return Http::recorded(static fn (Request $request): bool => str_contains($request->url(), $needle))->values()->map(static fn (array $pair): Request => $pair[0])->all();
    }

    /** Fixtures shaped after what the connectors read; no test can reach a channel. */
    private function theChannelsAnswer(): void
    {
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake([
            self::TY . '/product/product-categories' => fn () => $this->answers['trendyol_categories'] ?? Http::response(['categories' => [
                ['id' => 1, 'name' => 'Health', 'subCategories' => [['id' => 4101, 'name' => 'Vitamins', 'subCategories' => []], ['id' => 9202, 'name' => 'Vitamins 2', 'subCategories' => []]]],
                ['id' => 7, 'name' => 'Toys', 'subCategories' => []],
            ]]),
            self::TY . '/product/categories/*/attributes' => fn () => Http::response(['categoryAttributes' => array_map(static fn (string $name): array => [
                'attribute' => ['id' => crc32($name) % 1000, 'name' => $name], 'required' => true, 'allowCustom' => true, 'categoryAttributeValues' => [],
            ], $this->answers['trendyol_required'] ?? ['Renk'])]),
            self::TY . '/product/brands/*' => Http::response(['brands' => []]),
            self::TY . '/product/sellers/*' => static fn (Request $request) => $request->method() === 'POST' ? Http::response(['batchRequestId' => 'batch-1']) : Http::response(['content' => [], 'totalElements' => 0]),
            self::NOON . '/identity/public/v1/api/login' => Http::response('', 200, ['Set-Cookie' => 'noon_session=abc123; Path=/']),
            self::NOON . '/content/v1/categories/list' => Http::response(['categories' => ['4101', '9202']]),
            self::NOON . '/content/v1/categories/attributes/list' => Http::response(['attributes' => [['attribute_code' => 'Renk', 'is_mandatory' => true]]]),
            self::NOON . '/content/v1/product/upsert' => Http::response(['sku_parent' => 'P-1', 'status' => ['status_id' => 0]]),
            'https://api.amazon.com/auth/o2/token' => Http::response(['access_token' => 'Atza|token', 'token_type' => 'bearer', 'expires_in' => 3600]),
            self::SP . '/definitions/2020-09-01/productTypes?*' => Http::response(['productTypes' => [['name' => '4101', 'displayName' => 'Vitamins'], ['name' => '9202']]]),
            self::SP . '/definitions/2020-09-01/productTypes/*' => Http::response(['productType' => '4101', 'required' => ['item_name'], 'optionalAttributes' => ['colour']]),
            self::SP . '/listings/2021-08-01/items/*' => static fn (Request $request) => $request->method() === 'GET'
                ? Http::response(['errors' => [['code' => 'NOT_FOUND']]], 404) : Http::response(['status' => 'ACCEPTED', 'submissionId' => 'sub-1']),
        ]);
    }
}
