<?php

namespace Tests\Feature\Blog;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\LogUserBrowsingNavigationMiddleware;
use App\Http\Middleware\Localization;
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
 * A blog post is public only while it is active and published. The details page used to look a post up by slug alone, and a draft
 * copy was shown to anyone who added ?source=draft. The public page now shows only live posts. The draft is previewed only through
 * the admin area, behind its authentication and the marketing module's permission.
 */
class BlogPostVisibilityTest extends TestCase
{
    private const ACTIVE = 1;
    private const INACTIVE = 0;
    private const MARKETING_MODULE = 'marketing';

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
    }

    private function insertPost(string $slug, int $status, int $isPublished, string $liveTitle, ?string $draftTitle = null): int
    {
        $draftData = $draftTitle === null ? null : json_encode(['title' => $draftTitle, 'description' => 'Draft body']);

        return DB::table('blogs')->insertGetId([
            'slug' => $slug,
            'readable_id' => $slug,
            'writer' => 'Writer',
            'title' => $liveTitle,
            'description' => '<p>Live body</p>',
            'publish_date' => now()->subDay(),
            'is_published' => $isPublished,
            'status' => $status,
            'is_draft' => 0,
            'draft_data' => $draftData,
            'click_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function adminWithModules(array $modules): Admin
    {
        $roleId = 7;
        DB::table('admin_roles')->insert([
            'id' => $roleId,
            'name' => 'Test role',
            'module_access' => json_encode($modules),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (new Admin())->forceFill(['id' => 2, 'admin_role_id' => $roleId, 'status' => 1]);
    }

    public function test_a_live_post_is_shown_to_a_guest(): void
    {
        $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title');

        $this->get('/blog/live-post')
            ->assertOk()
            ->assertViewIs(VIEW_FILE_NAMES['frontend_blog_details_view'])
            ->assertSee('Live Title');
    }

    /**
     * The two blog routes a visitor reaches with ?locale= in the address. `FrontendBlogService::getCheckLocale()` walks the `language`
     * business setting to find the code that was asked for, and this world has no `language` row -- a fresh or partially configured
     * install, which is exactly the state `getDefaultLanguage()` was guarded against. `getWebConfig()` answers null for a setting with no
     * row, `foreach (null)` raises E_WARNING, and Laravel's error handler turns that into an ErrorException, so the page a guest asked for
     * is a 500 rather than the post. Nothing about the request is privileged: the parameter is in the URL.
     */
    public function test_a_live_post_is_shown_to_a_guest_who_names_a_language_in_the_address(): void
    {
        $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title');

        $this->get('/blog/live-post?locale=en')
            ->assertOk()
            ->assertSee('Live Title');
    }

    public function test_the_blog_list_is_shown_to_a_guest_who_names_a_language_in_the_address(): void
    {
        $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title');

        $this->get('/blog?locale=en')->assertOk();
    }

    /**
     * The shop lists Arabic right-to-left and English left-to-right, which is the website's own rule: the direction is the one the
     * language list DECLARES for an entry and is never derived from the language code.
     */
    private function theLanguagesTheShopPresents(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([
            ['id' => 1, 'name' => 'English', 'code' => 'en', 'status' => 1, 'default' => true, 'direction' => 'ltr'],
            ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'status' => 1, 'default' => false, 'direction' => 'rtl'],
        ])]);
        Cache::flush();
    }

    /**
     * Everything the blog layout reads that is not the direction.
     *
     * `AppServiceProvider` builds `web_config` and shares it into every template, and the whole block is inside
     * `if (!App::runningInConsole())`, so a PHPUnit process never gets it. What is shared here is scaffolding to let the template
     * compile and carries NOTHING these cases assert: the direction under test comes from the session, written by the request itself.
     * `cookie_setting` and `default_meta_content` must be keys rather than absent -- the layout's line 195 and
     * `partials/_robotsMetaContentData.blade.php`, which the list page includes, each read theirs with no `??` -- while `flash_deals` is
     * guarded and is left out on purpose, so a store that has never run a flash deal is the shape rendered here. Both unguarded reads are
     * consistent with the provider, which fills them in the block it runs for every request that is not a panel request.
     */
    private function theChromeTheBlogLayoutReads(): void
    {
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

    /**
     * The blog layout is the second template of the website proved to RENDER a direction, and the first that is not the maintenance page.
     *
     * `web-views/blogs/blog-layouts.blade.php` is reached only through the `/app/blog*` addresses -- `details.blade.php` extends it when
     * `$blogPlatform == 'app'` and the shop's own layout otherwise -- and no test had ever asked for one of those, which is the gap
     * axis-i:384 records as the blog layout rendering in no test. The layout states the direction TWICE, on the `<html>` element and in
     * the `system-session-direction` element its own scripts read, and both are asserted: a page whose markup says `rtl` while its
     * scripts are told `ltr` lays itself out both ways at once.
     */
    public function test_the_blog_layout_opens_right_to_left_for_a_reader_of_arabic(): void
    {
        $this->theLanguagesTheShopPresents();
        $this->theChromeTheBlogLayoutReads();
        $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title');

        $page = $this->get('/app/blog/live-post?locale=' . getLanguageCode('sa'))->assertOk()->assertSee('Live Title')->getContent();

        $this->assertSame('rtl', session('direction'), 'the locale parameter left no direction in the session');
        $this->assertMatchesRegularExpression('/<html\b[^>]*\sdir="rtl"/', $page, 'the blog layout did not open the page right to left');
        $this->assertStringContainsString(
            'id="system-session-direction" data-value="rtl"',
            $page,
            'the layout told its own scripts a direction that is not the one it laid the page out in',
        );
    }

    /** The same page for a reader of English, so the assertion above is about the language and not about the template having one answer. */
    public function test_the_blog_layout_opens_left_to_right_for_a_reader_of_english(): void
    {
        $this->theLanguagesTheShopPresents();
        $this->theChromeTheBlogLayoutReads();
        $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title');

        $page = $this->get('/app/blog/live-post?locale=' . getLanguageCode('en'))->assertOk()->getContent();

        $this->assertSame('ltr', session('direction'), 'the locale parameter left no direction in the session');
        $this->assertMatchesRegularExpression('/<html\b[^>]*\sdir="ltr"/', $page, 'the blog layout did not open the page left to right');
        $this->assertStringContainsString('id="system-session-direction" data-value="ltr"', $page);
    }

    /** The list page renders the same layout and is the address a reader arrives at first. */
    public function test_the_blog_list_in_the_app_layout_opens_right_to_left_for_a_reader_of_arabic(): void
    {
        $this->theLanguagesTheShopPresents();
        $this->theChromeTheBlogLayoutReads();
        $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title');

        $page = $this->get('/app/blog?locale=' . getLanguageCode('sa'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<html\b[^>]*\sdir="rtl"/', $page, 'the blog list did not open right to left');
    }

    public function test_a_draft_copy_is_never_shown_on_the_public_page_even_with_the_source_parameter(): void
    {
        $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title', draftTitle: 'Secret Draft Title');

        $this->get('/blog/live-post?source=draft')
            ->assertOk()
            ->assertSee('Live Title')
            ->assertDontSee('Secret Draft Title');
    }

    public function test_a_post_saved_as_a_draft_is_not_shown_to_a_guest(): void
    {
        $this->insertPost(slug: 'unpublished-post', status: self::ACTIVE, isPublished: 0, liveTitle: 'Unpublished Title');

        $this->get('/blog/unpublished-post')
            ->assertRedirect()
            ->assertDontSee('Unpublished Title');
    }

    public function test_an_inactive_post_is_not_shown_to_a_guest(): void
    {
        $this->insertPost(slug: 'inactive-post', status: self::INACTIVE, isPublished: 1, liveTitle: 'Inactive Title');

        $this->get('/blog/inactive-post')
            ->assertRedirect()
            ->assertDontSee('Inactive Title');
    }

    public function test_a_guest_gets_no_admin_draft_preview(): void
    {
        $postId = $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title', draftTitle: 'Secret Draft Title');

        $this->get(route('admin.blog.draft-preview', ['id' => $postId]))
            ->assertNotFound()
            ->assertDontSee('Secret Draft Title');
    }

    public function test_an_admin_with_the_marketing_module_previews_the_draft(): void
    {
        $postId = $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title', draftTitle: 'Draft Preview Title');

        $this->actingAs($this->adminWithModules([self::MARKETING_MODULE]), 'admin')
            ->get(route('admin.blog.draft-preview', ['id' => $postId]))
            ->assertOk()
            ->assertSee('Draft Preview Title');
    }

    public function test_an_admin_without_the_marketing_module_cannot_preview_the_draft(): void
    {
        $postId = $this->insertPost(slug: 'live-post', status: self::ACTIVE, isPublished: 1, liveTitle: 'Live Title', draftTitle: 'Secret Draft Title');

        $this->actingAs($this->adminWithModules(['orders']), 'admin')
            ->get(route('admin.blog.draft-preview', ['id' => $postId]))
            ->assertRedirect()
            ->assertDontSee('Secret Draft Title');
    }
}
