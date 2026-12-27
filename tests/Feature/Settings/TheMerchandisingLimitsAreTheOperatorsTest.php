<?php

namespace Tests\Feature\Settings;

use App\Services\Commerce\CampaignRules;
use App\Services\Commerce\CollectionRuleRegistry;
use App\Services\Commerce\ExperimentRules;
use App\Services\Commerce\MerchandisingRules;
use App\Services\Commerce\SegmentRules;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** Each limit of the merchandising screens is the figure the operator saved: the same request is kept under the larger one and cut or refused under the smaller. */
class TheMerchandisingLimitsAreTheOperatorsTest extends TestCase
{
    use SetsAnOperatingRule;

    public function test_a_collection_keeps_as_many_pinned_products_as_the_limit(): void
    {
        $this->assertSame([1, 2], $this->kept(limit: 'commerce_max_pins', figure: 2, sent: ['pins' => [1, 2, 3]], part: 'pins', column: 'id'));
        $this->assertSame([1, 2, 3], $this->kept(limit: 'commerce_max_pins', figure: 3, sent: ['pins' => [1, 2, 3]], part: 'pins', column: 'id'));
    }

    public function test_a_collection_leaves_out_as_many_products_as_the_limit(): void
    {
        $this->assertSame([4, 5], $this->kept(limit: 'commerce_max_exclusions', figure: 2, sent: ['excluded' => [4, 5, 6]], part: 'excluded'));
        $this->assertSame([4, 5, 6], $this->kept(limit: 'commerce_max_exclusions', figure: 3, sent: ['excluded' => [4, 5, 6]], part: 'excluded'));
    }

    public function test_a_collection_keeps_as_many_boosts_as_the_limit(): void
    {
        $boosts = array_map(static fn (int $id): array => ['kind' => 'brand', 'id' => $id, 'weight' => 5], [7, 8, 9]);

        $this->assertSame([7], $this->kept(limit: 'commerce_max_boosts', figure: 1, sent: ['boosts' => $boosts], part: 'boosts', column: 'id'));
        $this->assertSame([7, 8, 9], $this->kept(limit: 'commerce_max_boosts', figure: 3, sent: ['boosts' => $boosts], part: 'boosts', column: 'id'));
    }

    public function test_a_boost_heavier_than_the_limit_is_refused(): void
    {
        $boost = ['boosts' => [['kind' => 'brand', 'id' => 7, 'weight' => 50]]];

        $this->operatingRule(key: 'commerce_max_boost_weight', value: 49);
        $this->assertSame(['boost:weight_out_of_range'], $this->merchandising()->validate($boost)['errors']);
        $this->operatingRule(key: 'commerce_max_boost_weight', value: 50);
        $this->assertSame([], $this->merchandising()->validate($boost)['errors']);
    }

    public function test_a_chain_of_fallbacks_longer_than_the_limit_is_refused(): void
    {
        $this->plainTable(name: 'product_collections', columns: 'id merchandising created_at updated_at');
        DB::table('product_collections')->insert([
            ['id' => 1, 'merchandising' => json_encode(['fallback' => ['kind' => 'collection', 'id' => 2]])],
            ['id' => 2, 'merchandising' => json_encode(['fallback' => ['kind' => 'collection', 'id' => 3]])],
            ['id' => 3, 'merchandising' => null],
        ]);
        $toTheFirst = ['fallback' => ['kind' => 'collection', 'id' => 1]];

        $this->operatingRule(key: 'commerce_max_chain', value: 2);
        $this->assertNotSame([], $this->merchandising()->validate($toTheFirst, collectionId: 9)['errors']);
        $this->operatingRule(key: 'commerce_max_chain', value: 3);
        $this->assertSame([], $this->merchandising()->validate($toTheFirst, collectionId: 9)['errors']);
    }

    #[DataProvider('listsOfRules')]
    public function test_a_list_longer_than_the_limit_is_refused_and_told_the_limit(string $limit, int $below, callable $ask, string $refusal): void
    {
        $this->operatingRule(key: $limit, value: $below);
        $this->assertSame([$refusal . $below], $ask(array_fill(0, $below + 1, [])));

        $this->operatingRule(key: $limit, value: $below + 1);
        $this->assertNotContains($refusal . ($below + 1), $ask(array_fill(0, $below + 1, [])));
    }

    public static function listsOfRules(): array
    {
        return [
            'the rules of a collection' => ['commerce_max_collection_rules', 2, static fn (array $rows): array => app(CollectionRuleRegistry::class)->validate($rows)['errors'], 'rules:at_most_'],
            'the rules of a segment' => ['commerce_max_segment_rules', 2, static fn (array $rows): array => app(SegmentRules::class)->validate($rows)['errors'], 'rules:at_most_'],
            'the changes of a campaign' => ['commerce_max_campaign_overrides', 2, static fn (array $rows): array => app(CampaignRules::class)->validateOverrides($rows)['errors'], 'overrides:at_most_'],
            'the variants of an experiment' => ['commerce_max_variants', 2, static fn (array $rows): array => app(ExperimentRules::class)->validateVariants($rows, 'hero_slider')['errors'], 'variants:at_most_'],
        ];
    }

    private function kept(string $limit, int $figure, array $sent, string $part, ?string $column = null): array
    {
        $this->operatingRule(key: $limit, value: $figure);
        $kept = $this->merchandising()->validate($sent)['config'][$part];

        return $column === null ? $kept : array_column($kept, $column);
    }

    private function merchandising(): MerchandisingRules
    {
        return app(MerchandisingRules::class);
    }
}
