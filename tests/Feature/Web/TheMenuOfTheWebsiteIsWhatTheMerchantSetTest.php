<?php

namespace Tests\Feature\Web;

use App\Models\Category;
use App\Services\Theme\MainMenu;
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

    public function test_a_link_of_the_merchant_stands_in_the_bar_in_its_colour_and_in_its_season(): void
    {
        $day = static fn (int $days): string => now()->addDays($days)->format('Y-m-d\TH:i');
        $links = [
            ['menu_link', ['text' => 'Ramadan <b>', 'link' => '/ramadan', 'tone' => 'highlight', 'starts_on' => $day(-1), 'ends_on' => $day(1)]],
            ['menu_link', ['text' => 'Over', 'link' => '/over', 'ends_on' => $day(-1)]],
            ['menu_link', ['text' => 'Not yet', 'link' => '/soon', 'starts_on' => $day(1)]],
            ['menu_link', ['text' => 'Leads nowhere']],
            ['menu_link', ['text' => 'Gifts', 'link' => '/gifts', 'place' => 'over_the_departments']],
        ];

        $bar = $this->bar(blocks: $links);
        $this->assertSame(1, substr_count($bar, 'lk-menu-link'));
        $this->assertMatchesRegularExpression('/lk-menu-link is-highlight" href="[^"]*\/ramadan"><span>Ramadan &lt;b&gt;</', $bar);

        $wide = $this->wideMenu(blocks: $links);
        $this->assertSame(1, substr_count($wide, 'lk-menu-link '));
        $this->assertMatchesRegularExpression('/<ul class="category-menu">\s*<li class="lk-menu-links">\s*<a class="lk-menu-link is-like_the_others" href="[^"]*\/gifts"/', $wide);

        foreach (['as_a_list', 'side_and_pictures'] as $shown) {
            $phone = $this->phoneMenu(settings: ['phone_departments' => $shown], blocks: $links);
            $this->assertSame(1, substr_count($phone, 'lk-menu-link '));
            $this->assertLessThan(strpos($phone, 'Lips'), strpos($phone, 'Gifts'));
        }
    }

    public function test_no_more_than_three_pictures_stand_by_the_department_they_were_set_for(): void
    {
        $picture = static fn (?int $department, array $more = []): array => ['menu_tile', $more + ['category_id' => $department, 'image' => 'https://shop.test/tile.webp']];
        $departments = Str::of($this->wideMenu(blocks: [
            $picture(1, ['title' => 'New lips', 'link' => 'https://shop.test/new']),
            $picture(12),
            $picture(1, ['image' => '', 'title' => 'Without a picture']),
            $picture(99, ['title' => 'Of no department']),
            $picture(null, ['title' => 'Of none']),
            $picture(1, ['title' => 'A third']),
            $picture(1, ['title' => 'A fourth']),
        ]));

        $this->assertSame(1, $departments->substrCount('lk-menu-pictures'));
        $pictures = $departments->after('lk-menu-pictures');
        $this->assertSame(3, $pictures->substrCount('tile.webp"'));
        $this->assertMatchesRegularExpression('/href="https:\/\/shop\.test\/new">.*<span>New lips<.*href="[^"]*\/category\/glosses">.*<span>Glosses<.*<span>A third</s', $pictures->toString());
        $this->assertStringNotContainsString('A fourth', $pictures->toString());
        $this->assertGreaterThan($departments->position('/category/lips"'), $departments->position('lk-menu-pictures'));
        $this->assertGreaterThan($departments->position('lk-menu-pictures'), $departments->position('/category/bath"'));
    }

    public function test_nothing_is_added_to_the_menu_where_nothing_was_set(): void
    {
        foreach ([null, []] as $settings) {
            $this->assertStringNotContainsString('lk-menu', $this->bar(settings: $settings) . $this->wideMenu(settings: $settings) . $this->phoneMenu(settings: $settings));
        }
    }

    private function bar(?array $settings = [], array $blocks = []): string
    {
        return $this->drawn(from: '@foreach($mainMenu->linksInTheBar()', to: "@if(getWebConfig(name: 'product_brand'))", settings: $settings, blocks: $blocks);
    }

    private function wideMenu(?array $settings = [], array $blocks = []): string
    {
        return $this->drawn(from: '<ul class="category-menu">', to: '<li class="text-center">', settings: $settings, blocks: $blocks);
    }

    private function phoneMenu(?array $settings, array $blocks = []): string
    {
        return $this->drawn(from: "@inject('mainMenu'", to: '<ul class="navbar-nav">', settings: $settings, blocks: $blocks);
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

        return Blade::render($from . Str::before(Str::after(file_get_contents(resource_path(self::HEADER)), $from), $to), ['categories' => $this->departments(), 'mainMenu' => app(MainMenu::class)]);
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
