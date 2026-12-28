<?php

namespace Tests\Unit\Commerce;

use App\Services\Commerce\CollectionRuleRegistry;
use App\Services\Commerce\MerchandisingRules;
use App\Services\Commerce\RuleWords;
use App\Services\Commerce\SegmentRules;
use Tests\TestCase;

/** Every field, order, source and fault the rules know has words of its own: none falls through to the raw name of its code. */
class ARuleIsSaidAsASentenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        session()->put('local', 'en');
    }

    public function test_every_code_the_rules_know_has_its_words(): void
    {
        session()->put('local', 'sa');
        $said = [
            ...array_map(static fn (string $field): string => RuleWords::ofTheCustomer(field: $field), SegmentRules::FIELDS),
            ...array_map(static fn (string $field): string => RuleWords::ofTheProduct(field: $field), array_keys(CollectionRuleRegistry::FIELDS)),
            ...array_map(static fn (string $sort): string => RuleWords::ofTheOrder(sort: $sort), CollectionRuleRegistry::SORTS),
            ...array_map(static fn (string $source): string => RuleWords::ofTheSource(source: $source), MerchandisingRules::FALLBACK_SOURCES),
        ];

        $this->assertSame([], preg_grep('/\p{Arabic}/u', $said, PREG_GREP_INVERT));
    }

    public function test_a_rule_reads_with_the_names_of_what_it_holds(): void
    {
        $brand = RuleWords::ofTheRule(rule: ['field' => 'brand', 'operator' => 'in', 'value' => [3, 8]], names: ['brand' => [3 => 'Rose House']]);

        $this->assertStringContainsString('Rose House', $brand);
        $this->assertStringContainsString('8', $brand, 'a brand that was deleted still shows that something stands there');
        $this->assertStringContainsString('2.5', RuleWords::ofTheRule(rule: ['field' => 'price', 'operator' => 'between', 'value' => ['2.50', 9]]));
        $this->assertStringNotContainsString('1', RuleWords::ofTheRule(rule: ['field' => 'featured', 'operator' => 'equals', 'value' => 1]));
    }

    public function test_a_fault_names_its_line_and_no_code(): void
    {
        $said = RuleWords::ofTheFaults(errors: ['rule_2:value_must_be_a_number', 'pinned_and_excluded_at_once:7', 'rules:at_most_10']);

        $this->assertStringContainsString('(2)', $said);
        $this->assertStringContainsString('10', $said);
        $this->assertDoesNotMatchRegularExpression('/[a-z]_[a-z]/', $said);
    }
}
