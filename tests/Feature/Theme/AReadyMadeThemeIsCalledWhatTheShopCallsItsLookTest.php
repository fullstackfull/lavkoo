<?php

namespace Tests\Feature\Theme;

use App\Models\Theme;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Starters\StarterThemeLibrary;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/** A shop may call a look otherwise than whoever wrote it. The theme made from it came under a name put together from the key of the look, which nobody had ever read in the panel. */
final class AReadyMadeThemeIsCalledWhatTheShopCallsItsLookTest extends TestCase
{
    use BuildsThemeWorld;
    use OpensRealWebsitePages;

    private const CALLED = 'An evening of its own';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        $this->buildThemeWorld();
        app('translator')->load('*', 'new-messages', 'en');
        app('translator')->addLines(['new-messages.' . ExperiencePresets::all()['forest']['label'] => self::CALLED], 'en');
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    public function test_it_is_offered_and_added_under_the_name_the_shop_gave_its_look(): void
    {
        $library = app(StarterThemeLibrary::class);

        $this->assertSame(self::CALLED, $library->all()['forest']['name']);
        $this->assertContains('Home page (' . self::CALLED . ')', array_column($library->shelf(locale: 'en'), 'name'));
        $this->assertSame(self::CALLED, $library->install(starter: 'forest', storefront: 'SA')['theme']->refresh()->name);
    }

    public function test_the_name_is_one_whatever_language_the_panel_is_read_in(): void
    {
        $words = include resource_path('lang/en/new-messages.php');
        foreach (['en', 'sa'] as $language) {
            session(['local' => $language]);
            app()->setLocale($language);
            foreach (app(StarterThemeLibrary::class)->all() as $starter => $about) {
                $this->assertSame($starter === 'forest' ? self::CALLED : $words[$about['label']], $about['name'], $language);
            }
        }
    }

    public function test_a_theme_that_is_there_already_keeps_the_name_it_has(): void
    {
        $installed = app(StarterThemeLibrary::class)->install(starter: 'forest', storefront: 'SA')['theme'];
        $installed->update(['name' => 'Our winter']);

        $again = app(StarterThemeLibrary::class)->install(starter: 'forest', storefront: 'SA');

        $this->assertFalse($again['created']);
        $this->assertSame(['Our winter'], Theme::query()->pluck('name')->all());
    }
}
