<?php

namespace Tests\Feature\SalesChannels;

use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use App\Services\Storefront\StorefrontChoice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The taxonomy screen: the one surface that can WRITE what our categories, brands and product types are called on a channel
 * (H2-08, H2-09, H2-10).
 *
 * `ChannelTaxonomyMap` has read these answers since the table was added and nothing could write one, so the table shipped empty and had
 * to stay empty: a feature that cannot be filled in cannot be used, which is why the three criteria name an operator's mapping screen as
 * what is left of them. These cases drive the real screen through HTTP -- the form, the filters, the list and the forget button -- and
 * then ask the READER what it answers, so what is proven is that a mapping an operator records is the mapping a listing will use, not
 * that a row landed in a table.
 *
 * Recording changes nothing by itself: the reader answers null until `gcc.sales_channels.taxonomy_mapping.enabled` is on, which is the
 * state as this ships and the state the page says it is in. The last two cases hold both halves of that.
 */
class AdminChannelTaxonomyScreenTest extends AdminSalesChannelsTestCase
{
    private const OUR_CATEGORY = '41';

    private const THEIR_CATEGORY = '1234';

    /**
     * Every word these screens ask `translate()` for and that only this work could supply.
     *
     * `AdminPagesTestCase` fails any test that renders a page holding an untranslated key, because `translate()` writes the key into
     * `resources/lang/<locale>/new-messages.php` the first time it is asked for one -- but it can only report a CHANGED HASH, which
     * names nothing. This case names them, so a word dropped from a locale is a sentence and not a hexadecimal string.
     *
     * The last two belong to the listing draft rather than to this screen: the product type a draft offers comes from the mappings
     * recorded here, so the words arrived with the map and are guarded with it.
     */
    private const WORDS = [
        'Channel_Taxonomy', 'channel_taxonomy_subtitle', 'channel_taxonomy_is_being_read', 'channel_taxonomy_is_not_being_read',
        'record_a_mapping', 'channel_taxonomy_record_help', 'our_id', 'their_id', 'their_name_for_it', 'recorded_mappings', 'forget',
        'no_taxonomy_mappings_yet', 'no_taxonomy_mappings_yet_help', 'channel_taxonomy_mapping_recorded',
        'channel_taxonomy_mapping_not_recorded', 'channel_taxonomy_mapping_forgotten', 'channel_taxonomy_mapping_not_found',
        'choose_the_channels_product_type', 'the_channels_product_type_from_the_list_help',
        'the_channels_own_product_types', 'the_channels_own_product_types_help', 'read_the_channels_product_types', 'the_channels_product_types_were_never_read',
        'the_channels_product_types_were_read_on', 'channel_product_types_read', 'channel_product_types_could_not_be_read', 'a_channel_that_takes_a_brand_by_name_help',
        'listing_product_type_not_on_the_channels_list', 'the_product_type_is_chosen_in_its_own_place',
    ];

    /** The locales this platform ships words for. The other four `resources/lang` directories carry none of this module's text. */
    private const LOCALES = ['en', 'sa', 'ae'];

    protected function setUp(): void
    {
        parent::setUp();

        // The installation dump is not in this repository, so the module's own migration builds its table, exactly as the reader's test
        // does: what is tested is this migration's columns and its unique key, not a shape written out here by hand.
        (require database_path('migrations/2027_02_03_100000_create_channel_taxonomy_mappings_table.php'))->up();

        // The reader is a singleton and answers each question once per process, so a test that records a mapping mid-process has to be
        // able to ask again. `record()` forgets for the caller; this clears what the screen's own first read may have cached.
        app(ChannelTaxonomyMap::class)->forget();

        // The store's own category and brand the form names: an id of neither is refused.
        if (!Schema::hasTable('brands')) {
            Schema::create('brands', static function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
            });
        }
        DB::table('categories')->insert(['id' => self::OUR_CATEGORY, 'name' => 'Skin care']);
        DB::table('brands')->insert(['id' => 7, 'name' => 'Panadol']);
    }

    /**
     * Each kind the map knows is a word of its own, so a fourth kind added to `ChannelTaxonomyMap::KINDS` fails here until it has text
     * rather than printing the key to an operator.
     */
    public function test_the_taxonomy_screens_words_exist_in_every_locale(): void
    {
        $words = self::WORDS;

        foreach (ChannelTaxonomyMap::KINDS as $kind) {
            $words[] = 'channel_taxonomy_kind_' . $kind;
        }

        $owed = [];

        foreach (self::LOCALES as $locale) {
            $messages = require base_path("resources/lang/{$locale}/new-messages.php");

            foreach ($words as $key) {
                if (!array_key_exists($key, $messages) || trim((string) $messages[$key]) === '') {
                    $owed[] = "{$locale}: {$key}";
                }
            }
        }

        $this->assertSame([], $owed, 'these screens cannot be rendered until every one of these has text');
    }

    public function test_the_page_says_the_mappings_are_not_being_read_while_the_switch_is_off(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => false]);
        app(ChannelTaxonomyMap::class)->forget();

        $html = $this->get(route('admin.sales-channels.taxonomy.index'))->assertOk()->getContent();

        $this->assertStringContainsString(e(translate('channel_taxonomy_is_not_being_read')), $html);
        $this->assertStringNotContainsString(e(translate('channel_taxonomy_is_being_read')), $html);
        $this->assertStringContainsString(e(translate('no_taxonomy_mappings_yet')), $html, 'nothing is recorded on a fresh installation');
    }

    public function test_the_page_says_the_mappings_are_being_read_once_the_switch_is_on(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        app(ChannelTaxonomyMap::class)->forget();

        $html = $this->get(route('admin.sales-channels.taxonomy.index'))->assertOk()->getContent();

        $this->assertStringContainsString(e(translate('channel_taxonomy_is_being_read')), $html);
        $this->assertStringNotContainsString(e(translate('channel_taxonomy_is_not_being_read')), $html);
    }

    /** A category is mapped for a market where the shop sells in several, and for the shop where it sells in one; what was recorded for a market says so either way (DEF-PORT-61). */
    public function test_the_form_asks_for_a_market_only_where_the_shop_sells_in_several(): void
    {
        $this->record(['market' => 'KW']);
        $page = fn (): string => (string) $this->get(route('admin.sales-channels.taxonomy.index'))->assertOk()->getContent();

        config(['gcc.storefronts.enabled' => false]);
        $ofOne = $page();
        $this->assertStringNotContainsString('name="market"', $ofOne);
        $this->assertStringContainsString(e(translate('channel_taxonomy_record_help_of_one_country')), $ofOne);
        $this->assertStringContainsString(StorefrontChoice::nameOf(country: 'KW'), $ofOne, 'the mapping recorded for Kuwait is still told as that');
        $this->assertStringNotContainsString(StorefrontChoice::nameOf(country: 'QA'), $ofOne);

        config(['gcc.storefronts.enabled' => true]);
        $this->assertMatchesRegularExpression('/<select[^>]*name="market".*?value="QA".*?<\/select>/s', $page());
    }

    public function test_a_recorded_category_is_what_the_reader_answers_for_that_market(): void
    {
        $this->record(['market' => 'KW']);

        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        app(ChannelTaxonomyMap::class)->forget();

        $this->assertSame(
            self::THEIR_CATEGORY,
            app(ChannelTaxonomyMap::class)->productTypeFor(channel: 'trendyol', market: 'KW', localCategoryId: self::OUR_CATEGORY),
            'the screen wrote a row the reader cannot find, which is the one thing a mapping screen must not do',
        );
        $this->assertNull(
            app(ChannelTaxonomyMap::class)->productTypeFor(channel: 'trendyol', market: 'SA', localCategoryId: self::OUR_CATEGORY),
            'a mapping recorded for Kuwait is not an answer for Saudi Arabia: a channel uses different ids in different countries, which '
            . 'is what these criteria are about',
        );
    }

    public function test_a_mapping_with_no_market_answers_for_every_market(): void
    {
        $this->record(['market' => '']);

        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        app(ChannelTaxonomyMap::class)->forget();

        $map = app(ChannelTaxonomyMap::class);

        $this->assertSame(
            [self::THEIR_CATEGORY, self::THEIR_CATEGORY, self::THEIR_CATEGORY],
            [
                $map->productTypeFor(channel: 'trendyol', market: 'SA', localCategoryId: self::OUR_CATEGORY),
                $map->productTypeFor(channel: 'trendyol', market: 'KW', localCategoryId: self::OUR_CATEGORY),
                $map->productTypeFor(channel: 'trendyol', market: null, localCategoryId: self::OUR_CATEGORY),
            ],
            'a shop whose taxonomy is the same everywhere records one row per channel, and the blank market on the form is how it says so',
        );
    }

    public function test_recording_the_same_answer_again_replaces_it_rather_than_failing_on_the_unique_key(): void
    {
        $this->record(['market' => 'KW']);
        $this->forgetToasts();
        $firstRecordedAt = (string) DB::table('channel_taxonomy_mappings')->value('created_at');

        $this->travel(2)->seconds();
        $this->record(['market' => 'KW', 'remote_id' => '9999', 'remote_label' => 'Skin care, renamed']);

        $this->assertToastContains(translate('channel_taxonomy_mapping_recorded'), 'a correction is the ordinary case and must not be refused');
        $row = DB::table('channel_taxonomy_mappings')->first();
        $this->assertSame($firstRecordedAt, (string) $row->created_at, 'a correction must not move when the mapping was first recorded');
        $this->assertNotSame($firstRecordedAt, (string) $row->updated_at, 'and it must say when it was corrected');
        $this->assertSame(
            ['9999', 'Skin care, renamed'],
            [
                DB::table('channel_taxonomy_mappings')->where('local_id', self::OUR_CATEGORY)->value('remote_id'),
                DB::table('channel_taxonomy_mappings')->where('local_id', self::OUR_CATEGORY)->value('remote_label'),
            ],
        );
        $this->assertSame(1, DB::table('channel_taxonomy_mappings')->count(), 'one row says one thing: a correction leaves one row, not two');
    }

    public function test_the_form_refuses_a_channel_a_market_or_a_kind_this_platform_does_not_have(): void
    {
        foreach ([
            'a channel that is not connectable' => ['channel' => 'ebay'],
            'a kind the map does not hold' => ['kind' => 'colour'],
            'a market this platform does not serve' => ['market' => 'FR'],
            'no local id' => ['local_id' => ''],
            'no remote id' => ['remote_id' => ''],
        ] as $why => $broken) {
            $this->post(route('admin.sales-channels.taxonomy.store'), $this->form($broken))->assertRedirect();

            $this->assertSame(0, DB::table('channel_taxonomy_mappings')->count(), 'the screen recorded a mapping with ' . $why);
        }
    }

    public function test_the_list_shows_what_was_recorded_and_can_be_filtered_by_channel_and_kind(): void
    {
        $this->record(['market' => 'KW', 'remote_label' => 'Cilt bakimi']);
        $this->record(['channel' => 'amazon', 'kind' => ChannelTaxonomyMap::BRAND, 'local_id' => '7', 'remote_id' => 'B0ABC', 'remote_label' => 'Panadol']);

        $all = $this->recordedList();
        $this->assertStringContainsString('Cilt bakimi', $all);
        $this->assertStringContainsString('Panadol', $all);

        $trendyolOnly = $this->recordedList(['channel' => 'trendyol']);
        $this->assertStringContainsString('Cilt bakimi', $trendyolOnly);
        $this->assertStringNotContainsString('Panadol', $trendyolOnly, 'the channel filter is not applied');

        $brandsOnly = $this->recordedList(['kind' => ChannelTaxonomyMap::BRAND]);
        $this->assertStringContainsString('Panadol', $brandsOnly);
        $this->assertStringNotContainsString('Cilt bakimi', $brandsOnly, 'the kind filter is not applied');
    }

    /** The list of what was recorded, without the form above it: the form finds any of our brands and categories by name, recorded or not. */
    private function recordedList(array $filter = []): string
    {
        $parts = explode('class="k-spliced"', (string) $this->get(route('admin.sales-channels.taxonomy.index', $filter))->assertOk()->getContent());
        $this->assertCount(2, $parts, 'the page has one list of what was recorded');

        return $parts[1];
    }

    public function test_forgetting_a_mapping_takes_the_readers_answer_with_it(): void
    {
        $this->record(['market' => 'KW']);
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        app(ChannelTaxonomyMap::class)->forget();
        $id = (int) DB::table('channel_taxonomy_mappings')->value('id');

        // ASKED FIRST, so the answer is in the reader's own cache. A reader that was never asked answers null after the row goes whatever
        // the screen did about its cache, and this case would then prove nothing -- measured: the mutation that drops the cache clearing
        // left it green.
        $this->assertSame(
            self::THEIR_CATEGORY,
            app(ChannelTaxonomyMap::class)->productTypeFor(channel: 'trendyol', market: 'KW', localCategoryId: self::OUR_CATEGORY),
        );

        $this->post(route('admin.sales-channels.taxonomy.forget', $id))->assertRedirect();

        $this->assertSame(0, DB::table('channel_taxonomy_mappings')->count());
        $this->assertNull(
            app(ChannelTaxonomyMap::class)->productTypeFor(channel: 'trendyol', market: 'KW', localCategoryId: self::OUR_CATEGORY),
            'the reader answers each question once per process, so a forgotten mapping has to clear what was answered or a listing goes '
            . 'on using an id nobody has recorded',
        );
    }

    public function test_forgetting_a_mapping_that_is_not_there_says_so_and_changes_nothing(): void
    {
        $this->record(['market' => 'KW']);
        $this->forgetToasts();

        $this->post(route('admin.sales-channels.taxonomy.forget', 999999))->assertRedirect();

        $this->assertToastContains(translate('channel_taxonomy_mapping_not_found'));
        $this->assertSame(1, DB::table('channel_taxonomy_mappings')->count());
    }

    public function test_a_recorded_product_type_is_offered_to_a_draft_instead_of_a_free_text_field(): void
    {
        $this->record(['kind' => ChannelTaxonomyMap::PRODUCT_TYPE, 'market' => '', 'remote_id' => 'SKIN_CARE', 'remote_label' => 'Skin care']);

        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        app(ChannelTaxonomyMap::class)->forget();

        $this->assertSame(
            ['SKIN_CARE' => 'Skin care'],
            app(ChannelTaxonomyMap::class)->productTypesOf(channel: 'trendyol'),
            'the product types a screen offers are the ones an operator recorded here, with the label they typed',
        );
    }

    /**
     * Records one mapping through the real form.
     *
     * @param array<string, string> $overrides
     */
    private function record(array $overrides = []): void
    {
        $this->post(route('admin.sales-channels.taxonomy.store'), $this->form($overrides))->assertRedirect();
    }

    /**
     * @param array<string, string> $overrides
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'channel' => 'trendyol',
            'kind' => ChannelTaxonomyMap::PRODUCT_TYPE,
            'market' => 'KW',
            'local_id' => self::OUR_CATEGORY,
            'remote_id' => self::THEIR_CATEGORY,
            'remote_label' => null,
        ];
    }
}
