<?php

namespace Tests\Feature\Web;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** A composed home keeps the sheets its sections asked for and never gathers the plain home beside itself; a home that cannot be drawn falls back to the plain one. */
class TheHomePageAsksOnlyForWhatItShowsTest extends TestCase
{
    use BuildsProductCatalog;

    private string $views;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->views = storage_path('framework/testing/home-' . getmypid());
        File::ensureDirectoryExists("{$this->views}/layouts/front-end");
        File::ensureDirectoryExists("{$this->views}/theme-sections");
        File::put("{$this->views}/layouts/front-end/app.blade.php", "@stack('css_or_js')|@yield('content')");
        View::addLocation(resource_path('themes/default'));
        View::getFinder()->prependLocation($this->views);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->views);

        parent::tearDown();
    }

    public function test_the_sheets_of_the_sections_reach_the_page_and_the_plain_home_is_not_gathered(): void
    {
        $html = $this->home(sections: "@push('css_or_js') the sheet of the sections @endpush <b>composed</b>", plainHome: fn () => $this->fail('Nobody sees the plain home beside a composed one.'));

        $this->assertMatchesRegularExpression('/the sheet of the sections.*\|.*<b>composed<\/b>/s', $html);
    }

    public function test_the_plain_home_is_gathered_where_nothing_is_composed_or_the_sections_break(): void
    {
        foreach (['', "@php(throw new RuntimeException('a section broke'))"] as $sections) {
            try {
                $this->home(sections: $sections, plainHome: fn () => throw new RuntimeException('the plain home was asked for'));
                $this->fail('The plain home was not asked for.');
            } catch (\Throwable $exception) {
                $this->assertStringContainsString('the plain home was asked for', $exception->getMessage());
            }
        }
    }

    private function home(string $sections, callable $plainHome): string
    {
        File::put("{$this->views}/theme-sections/home.blade.php", $sections);
        File::delete(app('blade.compiler')->getCompiledPath("{$this->views}/theme-sections/home.blade.php"));

        return view('web-views.home', ['web_config' => ['meta_title' => 'Shop', 'brand_setting' => 0], 'plainHome' => $plainHome])->render();
    }
}
