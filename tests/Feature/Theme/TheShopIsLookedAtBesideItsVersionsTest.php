<?php

namespace Tests\Feature\Theme;

use App\Models\ThemeVersion;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\Studio\ShopInItsFrames;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/** The page of the design draws the shop itself, as customers see it and as the waiting draft will be, and looking at a draft there changes nothing about the shop its reader opens. */
class TheShopIsLookedAtBesideItsVersionsTest extends TestCase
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

    public function test_the_live_version_and_the_newest_draft_each_have_an_address_for_the_website_and_for_the_app(): void
    {
        $theme = $this->giveTheme(name: 'Test theme', active: true);
        $live = ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'published']);
        ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'draft']);
        $draft = ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'draft']);

        $frames = app(ShopInItsFrames::class)->of(theme: $theme->load('versions'));

        $this->assertSame([ShopInItsFrames::LIVE => $live->id, ShopInItsFrames::DRAFT => $draft->id], array_map(static fn (array $frame): int => $frame['version'], $frames));
        foreach ($frames as $frame) {
            $this->assertStringContainsString(StorefrontThemeRenderer::PREVIEW_VERSION_KEY . '=' . $frame['version'], $frame['web']);
            $this->assertStringNotContainsString(StorefrontThemeRenderer::PREVIEW_SURFACE_KEY . '=', $frame['web']);
            $this->assertStringContainsString(StorefrontThemeRenderer::PREVIEW_SURFACE_KEY . '=', $frame['app']);
        }
    }

    public function test_looking_at_a_draft_does_not_put_it_on_the_ordinary_address_of_the_shop(): void
    {
        $theme = $this->giveTheme(name: 'Test theme', active: true);
        ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'draft']);

        app(ShopInItsFrames::class)->of(theme: $theme->load('versions'));

        $this->assertNull(session(StorefrontThemeRenderer::PREVIEW_SESSION_KEY));
    }

    public function test_a_theme_customers_do_not_see_has_no_shop_of_today(): void
    {
        $theme = $this->giveTheme(name: 'Test theme');
        ThemeVersion::query()->create(['theme_id' => $theme->id, 'status' => 'published']);

        $this->assertSame([], app(ShopInItsFrames::class)->of(theme: $theme->load('versions')));
    }
}
