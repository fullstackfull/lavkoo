<?php

namespace Tests\Feature\Web;

use App\Models\Category;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** The menu of the website is as it was until the merchant sets something of it. What is drawn here is lifted out of the header itself. */
class TheMenuOfTheWebsiteIsWhatTheMerchantSetTest extends TestCase
{
    use BuildsProductCatalog;

    private const HEADER = 'themes/default/layouts/front-end/partials/_header.blade.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
    }

    public function test_the_departments_of_a_phone_are_a_list_until_they_are_asked_for_beside_their_pictures(): void
    {
        foreach ([null, ['phone_departments' => 'as_a_list'], ['phone_departments' => 'side_and_pictures', 'visible' => false]] as $settings) {
            $list = $this->phoneMenu(settings: $settings);
            $this->assertStringContainsString('__dropdown-menu-2', $list);
            $this->assertStringNotContainsString('lk-phone-departments', $list);
        }

        $pictured = $this->phoneMenu(settings: ['phone_departments' => 'side_and_pictures']);
        $this->assertStringNotContainsString('__dropdown-menu-2', $pictured);
        $this->assertSame(2, substr_count($pictured, 'role="tab"'));
        $this->assertSame(1, substr_count($pictured, 'aria-selected="true"'));
        $this->assertMatchesRegularExpression('/role="tabpanel" id="lk-department-1-held" aria-labelledby="lk-department-1" >.*\/category\/lips.*\/category\/lipsticks.*\/category\/glosses.*id="lk-department-2-held"[^>]+hidden/s', $pictured);
        $this->assertStringNotContainsString('lk-phone-departments__campaign', $pictured, 'there is no campaign the merchant did not put there');
    }

    public function test_a_campaign_stands_over_the_departments_and_leads_where_it_was_told(): void
    {
        $menu = $this->phoneMenu(settings: ['phone_departments' => 'side_and_pictures', 'image' => 'https://shop.test/season.webp', 'image_alt' => 'The season', 'link' => 'https://shop.test/season']);

        $this->assertMatchesRegularExpression('/<a class="lk-phone-departments__campaign"\s+href="https:\/\/shop\.test\/season"\s*>.*alt="The season".*role="tablist"/s', $menu);
    }

    private function phoneMenu(?array $settings): string
    {
        return $this->drawn(from: "@inject('mainMenu'", to: '<ul class="navbar-nav">', settings: $settings);
    }

    /** One part of the header, with two departments of which the first holds two more. */
    private function drawn(string $from, string $to, ?array $settings, array $blocks = []): string
    {
        $registry = app(SectionRegistry::class);
        $section = $settings === null ? null : [[
            'id' => 1, 'type' => 'main_menu', 'settings' => ['visible' => $settings['visible'] ?? true] + $registry->normalizeSettings('main_menu', $settings),
            'blocks' => array_map(static fn (array $block): array => ['type' => $block[0], 'settings' => $registry->normalizeBlockSettings($block[0], $block[1])], $blocks),
        ]];
        $this->mock(StorefrontThemeRenderer::class, static fn ($renderer) => $renderer->shouldReceive('sectionsFor')->with('header')->andReturn($section));

        return Blade::render($from . Str::before(Str::after(file_get_contents(resource_path(self::HEADER)), $from), $to), ['categories' => $this->departments()]);
    }

    /** @return Collection<int, Category> */
    private function departments(): Collection
    {
        $department = static fn (int $id, string $slug, array $held = []): Category => (new Category())
            ->forceFill(['id' => $id, 'name' => ucfirst($slug), 'slug' => $slug, 'icon' => '', 'icon_storage_type' => 'public'])
            ->setRelation('translations', collect())
            ->setRelation('childes', collect($held));

        return collect([
            $department(1, 'lips', [$department(11, 'lipsticks', []), $department(12, 'glosses', [])]),
            $department(2, 'bath'),
        ]);
    }
}
