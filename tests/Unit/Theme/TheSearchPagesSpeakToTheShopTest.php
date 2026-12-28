<?php

namespace Tests\Unit\Theme;

use App\Models\Product;
use App\Models\Shop;
use App\Services\Seo\AFaultInPlainWords;
use App\Services\Seo\SeoAuditService;
use App\Services\Seo\SeoTemplateRenderer;
use App\Services\Seo\WhatCanBeFound;
use App\Services\Seo\WordsOfAPattern;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

class TheSearchPagesSpeakToTheShopTest extends TestCase
{
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberLanguageFiles();

        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function test_everything_the_check_can_find_has_a_name_and_a_repair(): void
    {
        preg_match_all("/this->issue\('([a-z0-9_]+)'/", file_get_contents(app_path('Services/Seo/SeoAuditService.php')), $codes);
        $unknown = AFaultInPlainWords::of(code: 'a_fault_nobody_has_heard_of');

        $this->assertGreaterThan(10, count($codes[1]));
        foreach (array_unique($codes[1]) as $code) {
            $fault = AFaultInPlainWords::of(code: $code);
            $this->assertNotSame($unknown['name'], $fault['name'], "$code has no name");
            $this->assertNotSame('', $fault['repair'], "$code does not say what mends it");
        }
    }

    public function test_every_word_a_pattern_may_hold_is_said_in_words(): void
    {
        $offered = array_unique(array_merge(...array_values(SeoTemplateRenderer::AVAILABLE_VARIABLES)));

        $this->assertSame([], array_values(array_diff($offered, array_keys(WordsOfAPattern::inWords()))));
    }

    public function test_a_pattern_is_read_with_its_gaps_filled_in_and_the_rest_untouched(): void
    {
        $parts = WordsOfAPattern::partsOf(pattern: '{product_name} | sku {no_such_word}');

        $this->assertSame([true, false, true], array_column($parts, 'isFilledIn'));
        $this->assertSame([WordsOfAPattern::inWords()['product_name'], ' | sku ', '{no_such_word}'], array_column($parts, 'word'));
        $this->assertSame([], WordsOfAPattern::partsOf(pattern: null));
    }

    public function test_a_kept_row_is_recognised_by_the_name_of_its_model_and_by_its_bare_kind(): void
    {
        $this->assertSame('product', WhatCanBeFound::kindOf(seoableType: Product::class));
        $this->assertSame('vendor', WhatCanBeFound::kindOf(seoableType: Shop::class));
        $this->assertSame('page', WhatCanBeFound::kindOf(seoableType: 'page'));
        $this->assertNull(WhatCanBeFound::kindOf(seoableType: 'something else'));
        $this->assertNull(WhatCanBeFound::nameOf(kind: 'something else', id: 1));
    }

    /** The page gave the heading, the address and the structured data where nothing read them, so every product of every shop was said to lack all three. */
    public function test_the_check_of_the_products_is_told_what_the_page_of_a_product_has(): void
    {
        $page = file_get_contents(app_path('Http/Controllers/Admin/Settings/SeoHealthController.php'));
        $entity = substr($page, strpos($page, 'entity: ['), strpos($page, '],', strpos($page, "'is_indexable' =>")) - strpos($page, 'entity: ['));
        foreach (['title', 'description', 'h1', 'canonical_url', 'schema', 'is_indexable'] as $field) {
            $this->assertStringContainsString("'$field' =>", $entity);
        }

        $issues = app(SeoAuditService::class)->analyze(entity: [
            'title' => 'Satin lipstick in a warm rose by LAVKOO', 'description' => str_repeat('A lipstick that stays. ', 5),
            'h1' => 'Satin lipstick', 'canonical_url' => 'http://127.0.0.1/product/satin', 'schema' => ['Product'], 'is_indexable' => true,
        ]);
        $this->assertSame([], $issues);
    }
}
