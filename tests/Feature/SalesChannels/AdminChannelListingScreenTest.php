<?php

namespace Tests\Feature\SalesChannels;

use App\Models\Admin;
use App\Models\ChannelListingDraft;
use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use App\Services\SalesChannels\Listings\RegulatedProductGate;
use App\Services\SalesChannels\Support\ChannelOperations;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * The screen a person puts a product on a channel from: the draft, the check, the clearance, the send and the follow-up.
 *
 * What these tests are really about is that the screen claims nothing the pipeline did not do. Stray requests are refused throughout, so a test that passes while a channel
 * was called cannot exist: opening the screen must call nobody, saving a draft must send nothing, and a send that the host's switch refuses must say so rather than report
 * success. The pipeline itself is proved in ListingPublishingTest; this is the admin's side of it.
 */
class AdminChannelListingScreenTest extends AdminSalesChannelsTestCase
{
    /** An admin whose role carries the `sales_channels` module (built by the test schema), and one whose role does not. */
    private const CHANNELS_ADMIN = 4;
    private const CATALOG_ADMIN = 2;

    private const TYPE = 'HEALTH_PERSONAL_CARE';

    private SalesChannelAccount $account;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = $this->amazonAccount();
        $this->productId = $this->product(name: 'Vitamin C 500mg', code: 'VITC-500', barcode: '6281000000017');
        $this->makeTheProductFitToList($this->productId);
    }

    // ---- what the channel's catalogue said, on the screen ---------------------------------------------------------

    public function test_the_screen_offers_to_ask_the_channels_catalogue(): void
    {
        $this->saveTheDraft(['brand' => 'Acme']);

        $this->actingAs(Admin::findOrFail(self::CHANNELS_ADMIN), 'admin')
            ->get($this->screen())
            ->assertOk()
            ->assertSee(translate('ask_the_catalogue'), false);
    }

    public function test_a_catalogue_that_could_not_be_asked_is_shown_as_unknown_and_never_as_an_empty_catalogue(): void
    {
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $draft->forceFill([
            'catalog_match' => ['state' => 'unknown', 'reason' => 'channel_unreachable', 'candidates' => []],
            'catalog_read_at' => now(),
        ])->save();

        $response = $this->actingAs(Admin::findOrFail(self::CHANNELS_ADMIN), 'admin')->get($this->screen())->assertOk();

        $response->assertSee(translate('the_channels_catalogue_could_not_be_asked'));
        $response->assertSee(translate('catalog_channel_unreachable'));
        // The sentence that would invite a second listing of a product that is already listed.
        $response->assertDontSee(translate('the_channels_catalogue_holds_nothing_for_this_barcode'));
    }

    public function test_a_definite_zero_says_so_plainly(): void
    {
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $draft->forceFill(['catalog_match' => ['state' => 'none', 'candidates' => []], 'catalog_read_at' => now()])->save();

        $this->actingAs(Admin::findOrFail(self::CHANNELS_ADMIN), 'admin')
            ->get($this->screen())
            ->assertOk()
            ->assertSee(translate('the_channels_catalogue_holds_nothing_for_this_barcode'))
            ->assertDontSee(translate('the_channels_catalogue_could_not_be_asked'));
    }

    public function test_several_candidates_are_all_shown_with_a_button_for_each_and_the_channels_own_product_type(): void
    {
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $draft->forceFill([
            'catalog_match' => ['state' => 'several', 'candidates' => [
                ['external_id' => 'B07N4M94X4', 'title' => 'Vitamin C 500mg', 'brand' => 'Acme', 'product_type' => self::TYPE],
                ['external_id' => 'B08AAAAAAA', 'title' => 'Vitamin C 1000mg', 'brand' => 'Acme', 'product_type' => 'BEAUTY'],
            ]],
            'catalog_read_at' => now(),
        ])->save();

        $response = $this->actingAs(Admin::findOrFail(self::CHANNELS_ADMIN), 'admin')->get($this->screen())->assertOk();

        $response->assertSee(translate('the_channel_holds_more_than_one_product_with_this_barcode'), false);
        $response->assertSee('B07N4M94X4', false);
        $response->assertSee('B08AAAAAAA', false);
        // The channel's own word for the kind of thing it is, shown exactly as it came and never translated.
        $response->assertSee(self::TYPE, false);
        $response->assertSee('BEAUTY', false);
        $response->assertSee(translate('it_is_this_one'), false);
    }

    public function test_the_catalogue_is_asked_from_the_screen_and_the_product_a_person_picks_is_kept(): void
    {
        config(['sales_channels.enabled' => true, 'sales_channels.external_writes_enabled' => true]);
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $item = static fn (string $asin): array => [
            'asin' => $asin,
            'identifiers' => [['marketplaceId' => 'A17E79C6D8DWNP', 'identifiers' => [['identifier' => '6281000000017', 'identifierType' => 'EAN']]]],
            'productTypes' => [['marketplaceId' => 'A17E79C6D8DWNP', 'productType' => self::TYPE]],
            'summaries' => [['marketplaceId' => 'A17E79C6D8DWNP', 'itemName' => 'Vitamin C 500mg', 'brand' => 'Acme']],
        ];
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake([
            'https://api.amazon.com/auth/o2/token' => Http::response(['access_token' => 'Atza|token', 'token_type' => 'bearer', 'expires_in' => 3600]),
            'https://sellingpartnerapi-eu.amazon.com/catalog/2022-04-01/items*' => Http::response(['numberOfResults' => 2, 'items' => [$item('B07N4M94X4'), $item('B08AAAAAAA')]]),
        ]);

        $this->post(route('admin.sales-channels.listings.identify', $draft))->assertRedirect($this->screen());

        $this->assertToastContains(translate('choose_the_right_one_before_sending_anything'));
        $this->assertEmpty($draft->refresh()->catalog_external_id);
        $this->get($this->screen())->assertOk()->assertSee('B08AAAAAAA', false);

        $this->post(route('admin.sales-channels.listings.catalog-item', $draft), ['external_id' => 'B08AAAAAAA'])->assertRedirect($this->screen());

        $this->assertSame('B08AAAAAAA', (string) $draft->refresh()->catalog_external_id);
    }

    public function test_the_candidate_a_person_chose_is_marked_and_offers_no_button(): void
    {
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $draft->forceFill([
            'catalog_match' => ['state' => 'matched', 'candidates' => [['external_id' => 'B07N4M94X4', 'title' => 'Vitamin C 500mg', 'product_type' => self::TYPE]]],
            'catalog_read_at' => now(),
            'catalog_external_id' => 'B07N4M94X4',
        ])->save();

        $this->actingAs(Admin::findOrFail(self::CHANNELS_ADMIN), 'admin')
            ->get($this->screen())
            ->assertOk()
            ->assertSee(translate('this_one'), false)
            ->assertDontSee(translate('it_is_this_one'), false);
    }

    public function test_the_catalogue_panel_is_absent_until_the_catalogue_has_been_asked(): void
    {
        $this->saveTheDraft(['brand' => 'Acme']);

        $this->actingAs(Admin::findOrFail(self::CHANNELS_ADMIN), 'admin')
            ->get($this->screen())
            ->assertOk()
            ->assertDontSee(translate('what_the_channels_catalogue_says'), false);
    }

    /** The store's own data a product needs before any channel may be asked (ProductListingReadiness). */
    private function makeTheProductFitToList(int $productId): void
    {
        DB::table('products')->where('id', $productId)->update([
            'details' => '<p>Vitamin C, 500mg, 60 tablets.</p>',
            'category_ids' => json_encode([['id' => '7', 'position' => 1]]),
            // Absolute https URLs, which is what a shop of any size really has: its pictures sit on a CDN. A channel is given
            // the URL and fetches it, so this is also the only shape that can be checked without writing files to a disk.
            'thumbnail' => 'https://cdn.pharmacyksa.sa/thumb-' . $productId . '.png',
            'images' => json_encode([['image_name' => 'https://cdn.pharmacyksa.sa/front-' . $productId . '.png', 'storage' => 'public']]),
            'brand_id' => 3,
        ]);
    }

    private function screen(): string
    {
        return route('admin.sales-channels.listings.show', $this->productId);
    }

    /** @param array<string, string> $fields */
    private function saveTheDraft(array $fields, string $productType = self::TYPE): ChannelListingDraft
    {
        $rows = [];
        foreach (array_values($fields) as $index => $value) {
            $rows[$index] = ['name' => array_keys($fields)[$index], 'value' => $value];
        }
        $this->post(route('admin.sales-channels.listings.draft', ['product' => $this->productId, 'account' => $this->account->id]), [
            'product_type' => $productType,
            'variant_key' => '',
            'fields' => $rows,
        ])->assertRedirect($this->screen());

        return ChannelListingDraft::where('product_id', $this->productId)->firstOrFail();
    }

    // ---- the channel's own product type, instead of one typed per draft (H2-10) ----------------------------

    public function test_the_product_type_is_typed_while_an_operator_has_recorded_none(): void
    {
        $html = $this->get($this->screen())->assertOk()->getContent();

        $this->assertStringContainsString('id="product-type-' . $this->account->id . '" name="product_type"', $html);
        $this->assertStringNotContainsString(
            '<select class="form-select form-select-sm" id="product-type-',
            $html,
            'nothing is mapped, so this field has to stay exactly what it is today',
        );
    }

    public function test_a_recorded_type_changes_nothing_while_the_switch_is_off(): void
    {
        $this->recordTheChannelsProductType(localCategoryId: '7', remoteId: 'HEALTH_PERSONAL_CARE', label: 'Health and personal care');
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => false]);
        app(ChannelTaxonomyMap::class)->forget();

        $html = $this->get($this->screen())->assertOk()->getContent();
        $this->assertStringNotContainsString('<select class="form-select form-select-sm" id="product-type-', $html);

        $sql = [];
        DB::listen(static function ($query) use (&$sql): void {
            $sql[] = $query->sql;
        });

        $this->assertNull(
            $this->saveTheDraft(['brand' => 'Acme'], productType: '')->product_type,
            'the switch is what makes the map answer: with it off a recorded row must not reach a draft',
        );
        // And it asks the database NOTHING EXTRA to find that out, which is what the early return in
        // ListingDraftService::theProductTypeAnOperatorRecorded() is for and the only thing that distinguishes it from the map's own
        // dormancy. Without this the case passes with the guard removed -- measured.
        $this->assertSame(
            [],
            array_values(array_filter(
                $sql,
                static fn (string $statement): bool => str_contains($statement, 'channel_taxonomy_mappings')
                    || str_contains($statement, 'category_ids'),
            )),
            'a platform with this feature off must pay nothing for it on the draft path',
        );
    }

    public function test_the_product_type_is_chosen_from_the_channels_own_list_once_one_is_recorded(): void
    {
        $this->recordTheChannelsProductType(localCategoryId: '7', remoteId: 'HEALTH_PERSONAL_CARE', label: 'Health and personal care');
        $this->recordTheChannelsProductType(localCategoryId: '9', remoteId: 'BEAUTY', label: 'Beauty');

        $html = $this->get($this->screen())->assertOk()->getContent();

        $this->assertStringContainsString(
            '<select class="form-select form-select-sm" id="product-type-' . $this->account->id . '" name="product_type">',
            $html,
            'the list is recorded, so the field is a choice from it and not a string to retype',
        );
        $this->assertStringContainsString('<option value="HEALTH_PERSONAL_CARE"', $html);
        $this->assertStringContainsString('Health and personal care', $html);
        $this->assertStringContainsString('<option value="BEAUTY"', $html);
        $this->assertStringContainsString(e(translate('choose_the_channels_product_type')), $html);
    }

    public function test_a_type_the_draft_already_carries_stays_on_a_list_it_is_not_on(): void
    {
        $draft = $this->saveTheDraft(['brand' => 'Acme'], productType: 'TYPED_BY_HAND');
        $this->recordTheChannelsProductType(localCategoryId: '7', remoteId: 'HEALTH_PERSONAL_CARE', label: 'Health and personal care');

        $html = $this->get($this->screen())->assertOk()->getContent();

        $this->assertStringContainsString(
            '<option value="TYPED_BY_HAND" selected>',
            $html,
            'opening the screen would otherwise drop the type the draft was sent with, which is a listing changed by looking at it',
        );
        $this->assertSame('TYPED_BY_HAND', (string) $draft->fresh()->product_type);
    }

    public function test_a_draft_saved_with_no_type_takes_the_one_recorded_for_its_category(): void
    {
        $this->recordTheChannelsProductType(localCategoryId: '7', remoteId: 'HEALTH_PERSONAL_CARE', label: 'Health and personal care');

        $this->assertSame(
            'HEALTH_PERSONAL_CARE',
            (string) $this->saveTheDraft(['brand' => 'Acme'], productType: '')->product_type,
            'the type is recorded once for the store, not typed again per draft, account, product and variant',
        );
    }

    public function test_a_category_nobody_mapped_does_not_borrow_another_categorys_type(): void
    {
        $this->recordTheChannelsProductType(localCategoryId: '9', remoteId: 'BEAUTY', label: 'Beauty');

        $draft = $this->saveTheDraft(['brand' => 'Acme'], productType: '');

        $this->assertNull($draft->product_type);
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.check', $draft))->assertRedirect($this->screen());

        $this->assertSame(
            'listing_product_type_missing',
            $draft->fresh()->refusal_code,
            'a product whose category has no answer is reported as missing its type, never sent with a guessed one',
        );
    }

    /** One answer on the channel taxonomy map, in the table the module's own migration builds, with the reading switched on. */
    private function recordTheChannelsProductType(string $localCategoryId, string $remoteId, string $label): void
    {
        if (!Schema::hasTable(ChannelTaxonomyMap::TABLE)) {
            (require database_path('migrations/2027_02_03_100000_create_channel_taxonomy_mappings_table.php'))->up();
        }

        DB::table(ChannelTaxonomyMap::TABLE)->insert([
            'channel' => $this->account->channel,
            'market' => ChannelTaxonomyMap::EVERY_MARKET,
            'kind' => ChannelTaxonomyMap::PRODUCT_TYPE,
            'local_id' => $localCategoryId,
            'remote_id' => $remoteId,
            'remote_label' => $label,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        app(ChannelTaxonomyMap::class)->forget();
    }

    private function approveProductWrites(): void
    {
        $this->account->forceFill(['capability_approvals' => ((array) $this->account->capability_approvals) + [ChannelOperations::SCOPE_PRODUCT_WRITES => ['by' => 1]]])->save();
        $this->account = $this->account->fresh();
    }

    // ---- opening it ---------------------------------------------------------------------------------------

    public function test_the_screen_shows_the_account_and_calls_no_channel(): void
    {
        $response = $this->get($this->screen());

        $response->assertOk();
        $response->assertSee($this->account->name);
        $response->assertSee(translate('put_this_product_on_a_channel'));
        $response->assertSee(translate('product_channel_state_not_offered'));
        $this->assertNoSecretIn($response->getContent(), 'the listing screen');
        Http::assertNothingSent();
    }

    public function test_the_screen_says_the_hosts_listing_switch_is_off_rather_than_offering_to_send(): void
    {
        config(['sales_channels.listing.publish_enabled' => false]);

        $this->get($this->screen())->assertOk()->assertSee(translate('listing_publishing_is_off_on_this_host'));
    }

    public function test_the_screen_lists_what_the_store_has_not_finished_about_the_product(): void
    {
        DB::table('products')->where('id', $this->productId)->update(['details' => '', 'thumbnail' => null]);

        $response = $this->get($this->screen());

        $response->assertOk();
        $response->assertSee(translate('product_has_no_description'));
        $response->assertSee(translate('product_has_no_thumbnail'));
        Http::assertNothingSent();
    }

    /**
     * The module's readiness check does not require this table (the product card degrades instead of 503ing the catalogue), so the screen has to answer for itself when the
     * one migration it needs has not run — and name it, rather than showing the administrator a missing-table error.
     */
    public function test_without_its_own_migration_the_screen_names_the_migration_instead_of_failing(): void
    {
        Schema::drop('channel_listing_drafts');

        $this->get($this->screen())->assertOk()->assertSee('2026_11_12_100000_create_channel_listing_drafts_table');
        $this->post(route('admin.sales-channels.listings.draft', ['product' => $this->productId, 'account' => $this->account->id]), ['product_type' => self::TYPE])
            ->assertOk()
            ->assertSee('2026_11_12_100000_create_channel_listing_drafts_table');
    }

    public function test_the_product_form_card_links_to_the_screen(): void
    {
        $rendered = view('admin-views.partials._sales-channels-product', ['product' => DB::table('products')->where('id', $this->productId)->first()])->render();

        $this->assertStringContainsString($this->screen(), $rendered);
        $this->assertStringContainsString(translate('put_this_product_on_a_channel'), $rendered);
    }

    // ---- the draft ----------------------------------------------------------------------------------------

    public function test_saving_the_draft_stores_the_channels_own_fields_and_sends_nothing(): void
    {
        $draft = $this->saveTheDraft(['brand' => 'Acme', 'item_name' => 'Vitamin C 500mg']);

        $this->assertSame(self::TYPE, $draft->product_type);
        $this->assertSame('Acme', $draft->payload['brand']);
        $this->assertSame('Vitamin C 500mg', $draft->payload['item_name']);
        // The SKU is the draft service's decision, taken once from the product's own code, and the form never offers it.
        $this->assertSame('VITC-500', $draft->payload['sku']);
        $this->assertSame(ChannelListingDraft::DRAFT, $draft->state);
        $this->assertNull($draft->submitted_payload);
        $this->assertNull($draft->published_payload);
        $this->assertToastContains(translate('listing_draft_saved_nothing_sent'));
        Http::assertNothingSent();
    }

    public function test_saving_the_same_field_twice_edits_the_one_draft_and_keeps_the_newer_value(): void
    {
        $first = $this->saveTheDraft(['brand' => 'Acme']);
        $second = $this->saveTheDraft(['brand' => 'Beta Pharma']);

        $this->assertSame($first->id, $second->id, 'a second save made a second draft');
        $this->assertSame('Beta Pharma', $second->payload['brand']);
        $this->assertSame(1, ChannelListingDraft::where('product_id', $this->productId)->count());
    }

    public function test_a_blank_row_is_not_a_field_and_something_that_is_not_a_field_name_is_refused(): void
    {
        $this->post(route('admin.sales-channels.listings.draft', ['product' => $this->productId, 'account' => $this->account->id]), [
            'product_type' => self::TYPE,
            'fields' => [['name' => 'brand', 'value' => 'Acme'], ['name' => '', 'value' => 'nothing']],
        ])->assertRedirect($this->screen());

        $draft = ChannelListingDraft::where('product_id', $this->productId)->firstOrFail();
        // Read back by NAME: MySQL stores a JSON object in its own key order, and assertSame on arrays compares order too.
        $this->assertEqualsCanonicalizing(['brand' => 'Acme', 'sku' => 'VITC-500'], $draft->payload);

        $this->post(route('admin.sales-channels.listings.draft', ['product' => $this->productId, 'account' => $this->account->id]), [
            'product_type' => self::TYPE,
            'fields' => [['name' => 'brand"><script>', 'value' => 'Acme']],
        ])->assertSessionHasErrors(['fields.0.name'], null, 'draft_' . $this->account->id);

        $this->assertEqualsCanonicalizing(['brand' => 'Acme', 'sku' => 'VITC-500'], $draft->fresh()->payload, 'a refused request changed the draft');
    }

    // ---- checking it --------------------------------------------------------------------------------------

    public function test_checking_it_reports_the_stores_own_product_first_and_asks_no_channel(): void
    {
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        DB::table('products')->where('id', $this->productId)->update(['details' => '']);
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.check', $draft))->assertRedirect($this->screen());

        $this->assertSame(ChannelListingDraft::DRAFT, $draft->fresh()->state);
        $this->assertSame('product_data_not_ready', $draft->fresh()->refusal_code);
        $this->assertToastContains(translate('product_data_not_ready'));
        Http::assertNothingSent();
    }

    public function test_checking_it_says_what_the_channel_requires_is_unknown_rather_than_calling_it_ready(): void
    {
        // The account's read switches are on but nothing answers: a requirement that could not be read is never treated as "nothing is required".
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.check', $draft))->assertRedirect($this->screen());

        $draft = $draft->fresh();
        $this->assertSame(ChannelListingDraft::DRAFT, $draft->state);
        $this->assertSame('listing_requirements_unknown', $draft->refusal_code);
        $this->assertToastContains(translate('listing_requirements_unknown'));
    }

    public function test_the_owners_own_declared_requirements_make_a_complete_draft_ready_to_send(): void
    {
        $this->account->forceFill(['settings' => ((array) $this->account->settings) + [
            'listing_requirements' => [self::TYPE => ['required' => ['brand', 'item_name']]],
        ]])->save();
        $draft = $this->saveTheDraft(['brand' => 'Acme', 'item_name' => 'Vitamin C 500mg']);
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.check', $draft))->assertRedirect($this->screen());

        $this->assertSame(ChannelListingDraft::VALIDATED, $draft->fresh()->state);
        $this->assertToastContains(translate('listing_is_ready_to_send'));
        $this->get($this->screen())->assertOk()->assertSee(translate('requirements_declared_by_the_owner'));
    }

    // ---- sending it ---------------------------------------------------------------------------------------

    public function test_the_hosts_switch_being_off_refuses_the_send_and_nothing_leaves_this_host(): void
    {
        config(['sales_channels.listing.publish_enabled' => false]);
        $draft = $this->readyToSend();
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.publish', $draft))->assertRedirect($this->screen());

        $draft = $draft->fresh();
        $this->assertSame(ChannelListingDraft::VALIDATED, $draft->state, 'the draft was moved on although nothing was sent');
        $this->assertSame('listing_publishing_off', $draft->refusal_code);
        $this->assertNull($draft->submitted_at);
        $this->assertToastContains(translate('nothing_was_sent_and_here_is_why'));
        $this->assertToastContains(translate('listing_publishing_off'));
        Http::assertNothingSent();
    }

    public function test_without_the_recorded_approval_of_product_writes_nothing_is_sent(): void
    {
        config(['sales_channels.listing.publish_enabled' => true]);
        $draft = $this->readyToSend();
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.publish', $draft))->assertRedirect($this->screen());

        $this->assertSame('product_writes_approval_missing', $draft->fresh()->refusal_code);
        $this->assertToastContains(translate('product_writes_approval_missing'));
        Http::assertNothingSent();
    }

    public function test_a_live_account_needs_the_confirmation_box_ticked_before_anything_is_sent(): void
    {
        config(['sales_channels.listing.publish_enabled' => true, 'sales_channels.external_writes_enabled' => true]);
        $this->approveProductWrites();
        $draft = $this->readyToSend();

        $this->post(route('admin.sales-channels.listings.publish', $draft))->assertSessionHasErrors(['confirm_live'], null, 'publish_' . $draft->id);

        $this->assertNull($draft->fresh()->submitted_at);
        Http::assertNothingSent();
    }

    public function test_following_up_a_draft_that_is_not_with_the_channel_says_so_and_calls_nobody(): void
    {
        $draft = $this->readyToSend();
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.follow', $draft))->assertRedirect($this->screen());

        $this->assertToastContains(translate('listing_not_waiting_for_the_channel'));
        Http::assertNothingSent();
    }

    // ---- the pharmacy gate --------------------------------------------------------------------------------

    public function test_an_admin_who_does_not_hold_the_module_cannot_record_a_clearance(): void
    {
        config(['sales_channels.listing.regulated.mode' => RegulatedProductGate::MODE_STRICT, 'sales_channels.listing.regulated.name_patterns' => ['vitamin']]);
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $this->actingAs(Admin::findOrFail(self::CATALOG_ADMIN), 'admin');
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.clearance', $draft), ['reference' => 'SFDA-2026-11'])->assertRedirect($this->screen());

        $this->assertNull($draft->fresh()->regulatory_clearance);
        $this->assertToastContains(translate(RegulatedProductGate::CLEARANCE_NOT_PERMITTED));
    }

    public function test_an_admin_who_holds_the_module_records_the_clearance_with_their_own_id(): void
    {
        config(['sales_channels.listing.regulated.mode' => RegulatedProductGate::MODE_STRICT, 'sales_channels.listing.regulated.name_patterns' => ['vitamin']]);
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $this->actingAs(Admin::findOrFail(self::CHANNELS_ADMIN), 'admin');
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.clearance', $draft), ['reference' => 'SFDA-2026-11'])->assertRedirect($this->screen());

        $clearance = (array) $draft->fresh()->regulatory_clearance;
        $this->assertSame('SFDA-2026-11', $clearance['reference']);
        $this->assertSame(self::CHANNELS_ADMIN, (int) $clearance['by'], 'the clearance was recorded against somebody else');
        $this->assertToastContains(translate('regulatory_clearance_recorded'));
    }

    public function test_a_clearance_with_no_reference_is_refused_by_the_form(): void
    {
        $draft = $this->saveTheDraft(['brand' => 'Acme']);

        $this->post(route('admin.sales-channels.listings.clearance', $draft), ['reference' => ' '])
            ->assertSessionHasErrors(['reference'], null, 'clearance_' . $draft->id);

        $this->assertNull($draft->fresh()->regulatory_clearance);
    }

    // ---- withdrawing it -----------------------------------------------------------------------------------

    public function test_a_draft_can_be_withdrawn_and_the_channel_is_told_nothing(): void
    {
        $draft = $this->readyToSend();
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.withdraw', $draft))->assertRedirect($this->screen());

        $this->assertSame(ChannelListingDraft::WITHDRAWN, $draft->fresh()->state);
        $this->assertToastContains(translate('listing_draft_withdrawn'));
        Http::assertNothingSent();
    }

    public function test_a_draft_that_is_with_the_channel_is_not_withdrawn_behind_its_back(): void
    {
        $draft = $this->readyToSend();
        $draft->forceFill(['state' => ChannelListingDraft::SUBMITTED, 'submission_id' => 'sub-1', 'submitted_at' => now()])->save();
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.listings.withdraw', $draft))->assertRedirect($this->screen());

        $this->assertSame(ChannelListingDraft::SUBMITTED, $draft->fresh()->state);
        $this->assertToastContains(translate('listing_is_with_the_channel_follow_it_up_first'));
    }

    /** A draft the channel's own requirements accept, so that what is being tested is the gate and not the fields. */
    private function readyToSend(): ChannelListingDraft
    {
        $this->account->forceFill(['settings' => ((array) $this->account->settings) + [
            'listing_requirements' => [self::TYPE => ['required' => ['brand']]],
        ]])->save();
        $this->account = $this->account->fresh();
        $draft = $this->saveTheDraft(['brand' => 'Acme']);
        $this->post(route('admin.sales-channels.listings.check', $draft));

        return $draft->fresh();
    }
}
