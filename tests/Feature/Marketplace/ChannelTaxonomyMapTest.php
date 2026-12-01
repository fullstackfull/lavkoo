<?php

namespace Tests\Feature\Marketplace;

use App\Services\SalesChannels\Listings\ChannelTaxonomyMap;
use Illuminate\Database\Schema\Blueprint;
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
        $this->record(['channel' => 'trendyol', 'market' => 'KW', 'kind' => 'category', 'local_id' => '12', 'remote_id' => '9988']);

        $map = app(ChannelTaxonomyMap::class);

        $this->assertFalse($map->isEnabled());
        $this->assertNull($map->categoryFor('trendyol', 'KW', 12), 'a mapped row was read while the switch is off, so a draft would change before anybody turned it on');
        $this->assertSame([], $map->productTypesOf('trendyol', 'KW'));
    }

    public function test_a_markets_own_answer_wins_and_a_row_with_no_market_is_the_fallback(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        $this->record(['channel' => 'trendyol', 'market' => null, 'kind' => 'category', 'local_id' => '12', 'remote_id' => 'EVERYWHERE']);
        $this->record(['channel' => 'trendyol', 'market' => 'KW', 'kind' => 'category', 'local_id' => '12', 'remote_id' => 'KUWAIT']);

        $map = app(ChannelTaxonomyMap::class);

        $this->assertSame('KUWAIT', $map->categoryFor('trendyol', 'KW', 12), 'the market that has its own answer did not get it');
        $this->assertSame('EVERYWHERE', $map->categoryFor('trendyol', 'QA', 12), 'a market with no row of its own did not fall back to the general one');
        $this->assertSame('EVERYWHERE', $map->categoryFor('trendyol', null, 12), 'a caller that names no market did not get the general answer');
    }

    public function test_it_answers_null_rather_than_guessing(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        $this->record(['channel' => 'trendyol', 'market' => 'KW', 'kind' => 'brand', 'local_id' => '5', 'remote_id' => '771']);

        $map = app(ChannelTaxonomyMap::class);

        $this->assertSame('771', $map->brandFor('TRENDYOL', 'kw', 5), 'the channel and the market are compared case-insensitively, as everything else in this module compares them');
        $this->assertNull($map->brandFor('amazon', 'KW', 5), "another channel's mapping was served");
        $this->assertNull($map->brandFor('trendyol', 'KW', 6), 'an unmapped brand was answered with something');
        $this->assertNull($map->categoryFor('trendyol', 'KW', 5), "a brand's mapping was served as a category's");
        $this->assertNull($map->brandFor('trendyol', 'KW', null), 'a product with no brand was answered with something');
    }

    public function test_the_product_types_of_a_channel_are_offered_with_their_labels(): void
    {
        config(['gcc.sales_channels.taxonomy_mapping.enabled' => true]);
        $this->record(['channel' => 'amazon', 'market' => 'SA', 'kind' => 'product_type', 'local_id' => '12', 'remote_id' => 'SKIN_CARE', 'remote_label' => 'Skin care']);
        $this->record(['channel' => 'amazon', 'market' => null, 'kind' => 'product_type', 'local_id' => '13', 'remote_id' => 'VITAMIN', 'remote_label' => null]);

        $types = app(ChannelTaxonomyMap::class)->productTypesOf('amazon', 'SA');

        $this->assertSame(['SKIN_CARE' => 'Skin care', 'VITAMIN' => 'VITAMIN'], $types, 'a type with no label is offered by its own id rather than left out');
        $this->assertSame('SKIN_CARE', app(ChannelTaxonomyMap::class)->productTypeFor('amazon', 'SA', 12));
    }
}
