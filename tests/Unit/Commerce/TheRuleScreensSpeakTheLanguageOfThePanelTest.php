<?php

namespace Tests\Unit\Commerce;

use App\Services\Commerce\CampaignRules;
use App\Services\Commerce\CollectionRuleRegistry;
use App\Services\Commerce\CommerceWords;
use App\Services\Commerce\MerchandisingRules;
use App\Services\Commerce\SegmentRules;
use Tests\TestCase;

class TheRuleScreensSpeakTheLanguageOfThePanelTest extends TestCase
{
    public function test_every_field_operator_place_and_kind_has_an_arabic_word(): void
    {
        session()->put('local', 'sa');
        app()->setLocale('sa');

        $offered = array_merge(
            CampaignRules::SLOTS, CampaignRules::OVERRIDE_TYPES, MerchandisingRules::BOOST_KINDS, MerchandisingRules::FALLBACK_SOURCES,
            SegmentRules::FIELDS, SegmentRules::OPERATORS, array_keys(CollectionRuleRegistry::FIELDS),
            ...array_column(array_values(CollectionRuleRegistry::FIELDS), 'operators'),
        );
        foreach (array_unique($offered) as $word) {
            $this->assertMatchesRegularExpression('/^[\p{Arabic}\d\s]+$/u', CommerceWords::of($word), $word);
        }
    }

    public function test_the_four_screens_take_their_words_from_there(): void
    {
        foreach (['campaigns', 'collections', 'segments', 'experiments'] as $screen) {
            $page = file_get_contents(resource_path("views/admin-views/commerce/{$screen}.blade.php"));
            $this->assertStringContainsString('CommerceWords::all()', $page);
            $this->assertStringNotContainsString("replace(/_/g, ' ')", $page);
        }
    }
}
