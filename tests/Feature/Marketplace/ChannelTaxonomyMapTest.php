<?php

namespace Tests\Feature\Marketplace;

use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The small check of the taxonomy map (H2-08, H2-09, H2-10) — code-completion phase: it covers that the map is dormant until it is filled,
 * that a market's own answer beats the general one, and that it never guesses. The draft screens and a real channel are verification's.
 */
class ChannelTaxonomyMapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2027_02_03_100000_create_channel_taxonomy_mappings_table.php'))->up();
        app(ChannelTaxonomyMap::class)->forget();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(ChannelTaxonomyMap::TABLE);

        parent::tearDown();
    }

    private function record(array $row): void
    {
        DB::table(ChannelTaxonomyMap::TABLE)->insert($row + ['created_at' => now(), 'updated_at' => now()]);
        app(ChannelTaxonomyMap::class)->forget();
    }

    public function test_it_answers_nothing_while_it_is_switched_off(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => false]);
        $this->record(['channel' => 'trendyol', 'market' => 'KW', 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => '9988']);

        $map = app(ChannelTaxonomyMap::class);

        $this->assertFalse($map->isEnabled());
        $this->assertNull($map->productTypeFor('trendyol', 'KW', 12), 'a mapped row was read while the switch is off, so a draft would change before anybody turned it on');
        $this->assertSame([], $map->productTypesOf('trendyol', 'KW'));
    }

    public function test_a_markets_own_answer_wins_and_the_every_market_row_is_the_fallback(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        $this->record(['channel' => 'trendyol', 'market' => ChannelTaxonomyMap::EVERY_MARKET, 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => 'EVERYWHERE']);
        $this->record(['channel' => 'trendyol', 'market' => 'KW', 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => 'KUWAIT']);

        $map = app(ChannelTaxonomyMap::class);

        $this->assertSame('KUWAIT', $map->productTypeFor('trendyol', 'KW', 12), 'the market that has its own answer did not get it');
        $this->assertSame('EVERYWHERE', $map->productTypeFor('trendyol', 'QA', 12), 'a market with no row of its own did not fall back to the general one');
        $this->assertSame('EVERYWHERE', $map->productTypeFor('trendyol', null, 12), 'a caller that names no market did not get the general answer');
    }

    public function test_it_answers_null_rather_than_guessing(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        $this->record(['channel' => 'trendyol', 'market' => 'KW', 'kind' => 'brand', 'local_id' => '5', 'remote_id' => '771']);

        $map = app(ChannelTaxonomyMap::class);

        $this->assertSame('771', $map->brandFor('TRENDYOL', 'kw', 5), 'the channel and the market are compared case-insensitively, as everything else in this module compares them');
        $this->assertNull($map->brandFor('amazon', 'KW', 5), "another channel's mapping was served");
        $this->assertNull($map->brandFor('trendyol', 'KW', 6), 'an unmapped brand was answered with something');
        $this->assertNull($map->productTypeFor('trendyol', 'KW', 5), "a brand's mapping was served as a category's");
        $this->assertNull($map->brandFor('trendyol', 'KW', null), 'a product with no brand was answered with something');
    }

    public function test_the_product_types_of_a_channel_are_offered_with_their_labels(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        $this->record(['channel' => 'amazon', 'market' => 'SA', 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => 'SKIN_CARE', 'remote_label' => 'Skin care']);
        $this->record(['channel' => 'amazon', 'market' => ChannelTaxonomyMap::EVERY_MARKET, 'kind' => 'product_type', 'local_id' => '13', 'remote_id' => 'VITAMIN', 'remote_label' => null]);

        $types = app(ChannelTaxonomyMap::class)->productTypesOf('amazon', 'SA');

        $this->assertSame(['SKIN_CARE' => 'Skin care', 'VITAMIN' => 'VITAMIN'], $types, 'a type with no label is offered by its own id rather than left out');
        $this->assertSame('SKIN_CARE', app(ChannelTaxonomyMap::class)->productTypeFor('amazon', 'SA', 12));
    }

    /**
     * One answer per `(channel, market, kind, local_id)` is the DATABASE's rule, not a check in PHP: `market` is NOT NULL and the empty
     * string means every market, so the unique key stops a second row for one local id. With a nullable column it would not -- measured on
     * MariaDB 10.11.14, two `(channel, NULL, kind, id)` rows both insert, because a NULL is never equal to another NULL -- and one of our
     * categories could then carry two different remote ids with nothing to say which the channel would be sent.
     */
    public function test_the_unique_key_refuses_a_second_every_market_answer_for_one_of_ours(): void
    {
        $this->record(['channel' => 'trendyol', 'market' => ChannelTaxonomyMap::EVERY_MARKET, 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => 'FIRST']);

        $this->expectException(QueryException::class);

        $this->record(['channel' => 'trendyol', 'market' => ChannelTaxonomyMap::EVERY_MARKET, 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => 'SECOND']);
    }

    public function test_a_markets_own_answer_is_still_recorded_beside_the_every_market_one(): void
    {
        $this->record(['channel' => 'trendyol', 'market' => ChannelTaxonomyMap::EVERY_MARKET, 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => 'EVERYWHERE']);
        $this->record(['channel' => 'trendyol', 'market' => 'KW', 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => 'KUWAIT']);

        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        app(ChannelTaxonomyMap::class)->forget();

        $this->assertSame('KUWAIT', app(ChannelTaxonomyMap::class)->productTypeFor('trendyol', 'KW', 12));
        $this->assertSame('EVERYWHERE', app(ChannelTaxonomyMap::class)->productTypeFor('trendyol', 'QA', 12));
    }
}
