<?php

namespace Tests\Feature\Theme;

use App\Http\Controllers\Admin\Settings\AppBuilderController;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use Illuminate\Http\Request;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/** Each page of the app is drawn with the sections that stand on it, in their order, and a hidden section is not drawn. */
class ThePagesOfTheAppShowWhatStandsOnThemTest extends TestCase
{
    use BuildsThemeWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildThemeWorld();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        parent::tearDown();
    }

    public function test_a_page_is_drawn_with_the_shapes_of_its_visible_sections_in_their_order(): void
    {
        $theme = $this->giveTheme(name: 'Test theme', active: true);
        $live = ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'published']);
        $this->stand(version: $live, type: 'newsletter', order: 1);
        $this->assertSame(['form'], $this->drawnOn('home'));

        $draft = ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'draft']);
        $this->stand(version: $draft, type: 'category_grid', order: 2);
        $this->stand(version: $draft, type: 'hero_banner', order: 1);
        $this->stand(version: $draft, type: 'newsletter', order: 3, visible: false);
        $this->assertSame(['hero', 'circles'], $this->drawnOn('home'));
    }

    private function stand(ThemeVersion $version, string $type, int $order, bool $visible = true): void
    {
        ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => $type, 'sort_order' => $order, 'is_visible' => $visible, 'settings' => []]);
    }

    /** @return list<string> */
    private function drawnOn(string $page): array
    {
        return app(AppBuilderController::class)->pages(Request::create('/admin/app-builder/pages'))->getData()['drawn'][$page] ?? [];
    }
}
