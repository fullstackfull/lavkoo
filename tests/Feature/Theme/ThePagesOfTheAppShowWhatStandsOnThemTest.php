<?php

namespace Tests\Feature\Theme;

use App\Http\Controllers\Admin\Settings\AppBuilderController;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\SectionRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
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

    public function test_a_page_is_drawn_with_its_visible_sections_in_their_order(): void
    {
        $theme = $this->giveTheme(name: 'Test theme', active: true);
        $live = ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'published']);
        $this->stand(version: $live, type: 'newsletter', order: 1);
        $this->assertSame(['newsletter'], $this->drawnOn('home'));

        $draft = ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'draft']);
        $this->stand(version: $draft, type: 'category_grid', order: 2);
        $this->stand(version: $draft, type: 'hero_banner', order: 1);
        $this->stand(version: $draft, type: 'newsletter', order: 3, visible: false);
        $this->assertSame(['hero_banner', 'category_grid'], $this->drawnOn('home'));
    }

    public function test_no_two_sections_of_one_family_look_alike_in_the_catalogue(): void
    {
        foreach (app(SectionRegistry::class)->catalogue(null) as $family) {
            $drawings = collect($family['types'])->map(static fn (array $type, string $kind): string => Blade::render('<x-k.shape :kind="$kind" :of="$of" />', ['kind' => $kind, 'of' => $type['preview'] ?? 'block']));
            $alike = $drawings->groupBy(static fn (string $drawing): string => $drawing, preserveKeys: true)->filter(static fn ($same): bool => $same->count() > 1)->map(static fn ($same): string => $same->keys()->implode(' = '));

            $this->assertSame([], $alike->values()->all());
        }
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
