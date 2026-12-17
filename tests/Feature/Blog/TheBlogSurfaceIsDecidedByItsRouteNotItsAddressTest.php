<?php

namespace Tests\Feature\Blog;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\LogUserBrowsingNavigationMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Admin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * The blog serves two surfaces from one set of actions: the website's pages, and the stripped webview the mobile
 * applications open under `/app`. Which one a reader gets was decided by `strpos(url()->current(), '/app')`, at
 * TWELVE sites -- the same four lines copied three times, in the list action, the popular-list action and the
 * details view.
 *
 * `strpos` asks whether '/app' appears ANYWHERE in the address. `/blog/apple-watch-review` contains it, inside
 * the slug, so the website's reader was handed the application's shell: no site header, no footer, the
 * "download our app" card suppressed, and every link in the page pointing at `app.blog.*`. Slugs are made from
 * titles, so "Apple" is an ordinary word for a shop's blog rather than a contrived one, and an install served
 * from any path holding "app" did the same to every post it has.
 *
 * The surface is the ROUTE that matched, which is the only thing that actually distinguishes the two: the three
 * `/app` addresses are named `app.blog.*` and nothing else is. The admin's draft preview renders the same
 * details view through `admin.blog.draft-preview` and gets the website's surface, which is the answer it got
 * before.
 *
 * `/popular-blog` and `/app/popular-blog` are driven here for the first time; before this test the only file in
 * the repository that named either was the route fixture.
 */
class TheBlogSurfaceIsDecidedByItsRouteNotItsAddressTest extends TestCase
{
    private const ACTIVE = 1;

    /** The slug that reads as the app surface to a substring test, and as an ordinary post to a reader. */
    private const SLUG_THAT_CONTAINS_APP = 'apple-watch-review';

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, LogUserBrowsingNavigationMiddleware::class,
        ]);

        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        DB::table('business_settings')->insert([
            'type' => 'blog_feature_active_status', 'value' => json_encode(1), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::create('guest_users', function (Blueprint $table) {
            $table->id();
            $table->string('ip_address')->nullable();
            $table->timestamps();
        });
        Schema::create('admin_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->text('module_access')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('blog_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->integer('priority')->default(0);
            $table->integer('click_count')->default(0);
            $table->timestamps();
        });
        Schema::create('blogs', function (Blueprint $table) {
            $table->id();
            $table->mediumText('slug');
            $table->string('readable_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('writer')->nullable();
            $table->string('title');
            $table->longText('description');
            $table->string('image')->nullable();
            $table->string('image_storage_type', 15)->nullable();
            $table->string('draft_image')->nullable();
            $table->string('draft_image_storage_type', 15)->nullable();
            $table->datetime('publish_date')->nullable();
            $table->tinyInteger('is_published')->default(0);
            $table->tinyInteger('status')->default(0);
            $table->tinyInteger('is_draft')->default(0);
            $table->text('draft_data')->nullable();
            $table->integer('click_count')->default(0);
            $table->timestamps();
        });
        Schema::create('blog_translations', function (Blueprint $table) {
            $table->id();
            $table->string('translation_type');
            $table->unsignedBigInteger('translation_id');
            $table->string('key');
            $table->text('value')->nullable();
            $table->string('locale', 10)->nullable();
            $table->tinyInteger('is_draft')->default(0);
            $table->timestamps();
        });
        Schema::create('blog_seos', function (Blueprint $table) {
            $table->id();
            $table->integer('blog_id');
            $table->timestamps();
        });

        $this->theChromeBothSurfacesRead();
    }

    /**
     * Scaffolding, asserted by nothing here.
     *
     * `AppServiceProvider` builds `web_config` and shares it into every template, and the whole block is behind a
     * probe for the settings table, so a PHPUnit process that creates that table in `setUp` never gets it. Both
     * layouts read the shop's chrome from it with no `??`, so without this every case below is a 500 instead of
     * the surface it is here to name -- and a 500 is not what a reader of the live site gets, where the provider
     * has filled it in. The language row is what the direction is read from, and a shop with one language is the
     * plainest world these cases can be asked in.
     */
    private function theChromeBothSurfacesRead(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'status' => 1, 'default' => true, 'direction' => 'ltr'],
        ])]);
        Cache::flush();
        View::share('web_config', [
            'company_name' => 'The Shop',
            'fav_icon' => ['path' => '/favicon.png'],
            'primary_color' => '#0177C0',
            'secondary_color' => '#EDF3F8',
            'cookie_setting' => null,
            'default_meta_content' => null,
            'meta_title' => 'The Shop',
            'meta_description' => 'Everything the shop sells',
            'web_logo' => ['path' => '/logo.png'],
        ]);
    }

    private function anAdminWhoMayPreview(): Admin
    {
        DB::table('admin_roles')->insert([
            'id' => 7,
            'name' => 'Test role',
            'module_access' => json_encode(['marketing']),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (new Admin())->forceFill(['id' => 2, 'admin_role_id' => 7, 'status' => 1]);
    }

    private function insertLivePost(string $slug): void
    {
        DB::table('blogs')->insert([
            'slug' => $slug,
            'readable_id' => $slug,
            'writer' => 'Writer',
            'title' => 'A post about a watch',
            'description' => '<p>Live body</p>',
            'publish_date' => now()->subDay(),
            'is_published' => 1,
            'status' => self::ACTIVE,
            'is_draft' => 0,
            'click_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, string> the four names the surface links with */
    private static function websiteRoutes(): array
    {
        return [
            'blogPlatform' => 'web',
            'blogListRoute' => 'frontend.blog.index',
            'popularBlogListRoute' => 'frontend.blog.popular-blog',
            'blogDetailsRoute' => 'frontend.blog.details',
        ];
    }

    /** @return array<string, string> */
    private static function applicationRoutes(): array
    {
        return [
            'blogPlatform' => 'app',
            'blogListRoute' => 'app.blog.index',
            'popularBlogListRoute' => 'app.blog.popular-blog',
            'blogDetailsRoute' => 'app.blog.details',
        ];
    }

    private function assertSurfaceOf(string $address, array $expected): void
    {
        $response = $this->get($address)->assertOk();

        foreach ($expected as $key => $value) {
            $response->assertViewHas($key, $value);
        }
    }

    public function test_a_post_whose_slug_contains_app_is_served_the_websites_surface(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);

        $this->assertSurfaceOf('/blog/' . self::SLUG_THAT_CONTAINS_APP, self::websiteRoutes());
    }

    public function test_the_page_of_a_post_whose_slug_contains_app_carries_the_websites_platform(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);

        $this->get('/blog/' . self::SLUG_THAT_CONTAINS_APP)
            ->assertOk()
            ->assertSee('data-platform="web"', false);
    }

    public function test_the_same_post_under_the_app_prefix_is_still_the_applications_surface(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);

        $this->assertSurfaceOf('/app/blog/' . self::SLUG_THAT_CONTAINS_APP, self::applicationRoutes());
    }

    public function test_an_ordinary_post_is_served_the_websites_surface(): void
    {
        $this->insertLivePost(slug: 'live-post');

        $this->assertSurfaceOf('/blog/live-post', self::websiteRoutes());
    }

    public function test_the_blog_list_is_the_websites_surface(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);

        $this->assertSurfaceOf('/blog', self::websiteRoutes());
    }

    public function test_the_blog_list_under_the_app_prefix_is_the_applications_surface(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);

        $this->assertSurfaceOf('/app/blog', self::applicationRoutes());
    }

    public function test_the_popular_list_renders_for_a_website_reader(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);

        $this->assertSurfaceOf('/popular-blog', self::websiteRoutes());
    }

    public function test_the_popular_list_under_the_app_prefix_is_the_applications_surface(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);

        $this->assertSurfaceOf('/app/popular-blog', self::applicationRoutes());
    }

    public function test_the_popular_list_can_be_searched_by_a_website_reader(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);

        $this->assertSurfaceOf('/popular-blog?search=watch', self::websiteRoutes());
    }

    /**
     * The admin's draft preview renders the same details view, through `admin.blog.draft-preview`, and must keep
     * the answer it had: `/admin/blog/draft-preview/1` holds no '/app', so it read as the website before and
     * `routeIs('app.blog.*')` says the same. This is the one caller of the view that is neither of the two public
     * surfaces, and nothing else in the repository asserts which surface it gets.
     */
    public function test_the_admins_draft_preview_is_served_the_websites_surface(): void
    {
        $this->insertLivePost(slug: self::SLUG_THAT_CONTAINS_APP);
        $postId = DB::table('blogs')->value('id');

        $response = $this->actingAs($this->anAdminWhoMayPreview(), 'admin')
            ->get(route('admin.blog.draft-preview', ['id' => $postId]))
            ->assertOk();

        foreach (self::websiteRoutes() as $key => $value) {
            $response->assertViewHas($key, $value);
        }
    }

    /**
     * The census. A surface decided from the address is the defect this test exists for, so no file of the
     * module may ask whether the address CONTAINS '/app' -- by `strpos`, `str_contains`, `strstr` or a match.
     *
     * Comment lines are skipped, and that is not a hole: the fix's own docblock names the call it replaced, which
     * is how a reader learns why the reader exists, and prose decides no surface. Only a line of code can.
     *
     * @return iterable<string, array{string}>
     */
    public static function blogSourceFiles(): iterable
    {
        $root = dirname(__DIR__, 3) . '/Modules/Blog';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (preg_match('/\.php$/', $file->getFilename())) {
                yield substr($file->getPathname(), strlen(dirname(__DIR__, 3)) + 1) => [$file->getPathname()];
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('blogSourceFiles')]
    public function test_no_file_of_the_module_decides_the_surface_from_the_address(string $file): void
    {
        $offenders = [];

        foreach (file($file, FILE_IGNORE_NEW_LINES) as $number => $line) {
            if (preg_match('#^\s*(\*|//|/\*)#', $line)) {
                continue;
            }
            if (preg_match('/(strpos|stripos|strstr|str_contains)\s*\([^)]*url\s*\(\s*\)|url\s*\(\s*\)[^;]*(strpos|str_contains)\s*\(/', $line)) {
                $offenders[] = ($number + 1) . ': ' . trim($line);
            }
        }

        $this->assertSame([], $offenders, 'The blog surface is the route that matched, not a substring of the address: ' . $file . "\n" . implode("\n", $offenders));
    }
}
