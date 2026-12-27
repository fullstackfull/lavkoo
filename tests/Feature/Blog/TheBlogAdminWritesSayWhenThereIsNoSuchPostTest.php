<?php

namespace Tests\Feature\Blog;

use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\app\Http\Controllers\Admin\BlogCategoryController;
use Modules\Blog\app\Http\Controllers\Admin\BlogController;
use Modules\Blog\app\Http\Requests\BlogCategoryAddRequest;
use Modules\Blog\app\Http\Requests\BlogCategoryUpdateRequest;
use Modules\Blog\app\Http\Requests\BlogUpdateRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsBlogSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The blog module's admin screens answer an id they have no post or category for, where every refusal they need was already
 * in the file beside them.
 *
 * `Modules/Blog/app/Http/Controllers/Admin/BlogController`:
 *
 *   - `updateBlogStatus()` was `$blog = $this->blog->find($id); $blog->update([...])`. An id no row matches is a fatal on
 *     null, and the method answered `status_update_successfully` whatever happened. `update()` in the same file refuses an
 *     id with `['status' => 0, 'message' => translate('Blog_not_found')]` and `delete()` flashes the same word.
 *   - `getUpdateView()` and `draftEdit()` handed `->first()` straight to a view. `admin-views.blog.edit` reads
 *     `$blog['slug']` into `route('frontend.blog.details', ...)` on its line 18 -- a required parameter given null, which
 *     is a `UrlGenerationException` -- and `$blog->publish_date->format('Y-m-d')` on its line 89, which is the fatal.
 *     `admin-views.blog.draft-edit` reads `$blog['id']` on line 18 and the same `->format()` on line 82. `draftPreview()`,
 *     the method between them, has always had `abort_unless($blog, 404)`.
 *   - `clearDraft()` ran `$blog->delete();` and then `$blog->seoInfo->delete();`. `seoInfo` is a `belongsTo` and answers
 *     null for a post with no `blog_seos` row -- which the line four above it already allows for, reading the same relation
 *     as `$blog?->seoInfo?->image`. The post was deleted and the request then died, so the operator saw a 500 for an action
 *     that had in fact half happened.
 *
 * `BlogCategoryController`: `update()`, `updateStatus()` and `deleteCategory()` are `->where('id', $id)->update(...)` and
 * `->delete()`, which touch no row for an id that matches none and raise nothing, and each answered
 * `category_updated_successfully`, `Status_updated_successfully` or `Category_deleted_successfully.` either way.
 * `getCategoryInfo()` beside them has always used `findOrFail`.
 *
 * And `add()` could not write a category at all. `BlogCategoryService::getAddData()` builds `slug`, `status` and
 * `click_count` beside the name, `BlogCategory::$fillable` is `['name', 'created_at', 'updated_at']`, and `create()` drops
 * what is not fillable: `blog_categories.slug` is `mediumText` NOT NULL with no default, so the INSERT was missing a column
 * the database refuses to leave empty. `Blog::$fillable` next to it lists `slug`, `status` and `click_count`, so the three
 * are the sibling's own convention rather than a widening -- and `update()` wrote all of them already, because a builder
 * update does not consult `$fillable`.
 *
 * Why this module has no twin to compare against: `docs/gcc/tools/which_refusals_one_side_makes_alone.php` pairs a LEFT
 * directory against a RIGHT one, and `Modules/Blog` has an admin surface and no vendor one. Every twin here is in the same
 * file as the hole, which a left-against-right census cannot see at all.
 *
 * `Blog_not_found` is this file's own word at four call sites and has text in `en`, `ae` and `sa`; `category_not_found` has
 * text in all seven. No word new to the application, and `resources/lang` untouched.
 */
class TheBlogAdminWritesSayWhenThereIsNoSuchPostTest extends TestCase
{
    use BuildsBlogSchema;
    use RestoresLanguageFiles;

    private const A_PUBLISHED_POST = 1;

    private const A_DRAFT_WITH_NO_SEO_ROW = 2;

    private const A_DRAFT_WITH_A_SEO_ROW = 3;

    private const NO_SUCH_POST = 99;

    private const A_CATEGORY = 1;

    private const NO_SUCH_CATEGORY = 99;

    private const ACTIVE = 1;

    private const INACTIVE = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildBusinessSettingsUnlessTheyAreThere();
        $this->buildBlogSchema();

        // `Blog::boot()`'s `saved` hook writes here whenever `image` or `draft_image` is dirty, which clearing a draft makes it.
        // Production's shape, from `database/migrations/2024_05_30_101603_create_storages_table.php`: only `key` may be empty,
        // and `data_id` is a string of 100, not an integer.
        Schema::create('storages', function (Blueprint $table): void {
            $table->id();
            $table->string('data_type');
            $table->string('data_id', 100)->index();
            $table->string('key')->nullable();
            $table->string('value')->index();
            $table->timestamps();
        });

        $this->insertBlogCategory(id: self::A_CATEGORY, name: 'Health');
        $this->insertBlogPost(
            slug: 'a-published-post',
            status: self::ACTIVE,
            isPublished: 1,
            title: 'A published post',
            categoryId: self::A_CATEGORY,
        );
        foreach ([self::A_DRAFT_WITH_NO_SEO_ROW, self::A_DRAFT_WITH_A_SEO_ROW] as $draft) {
            $this->insertBlogPost(
                slug: 'a-draft-' . $draft,
                status: self::INACTIVE,
                isPublished: 0,
                title: 'A draft',
                draftData: json_encode(['title' => 'A draft', 'description' => 'Draft body']),
                categoryId: self::A_CATEGORY,
                isDraft: 1,
                draftImage: 'draft-' . $draft . '.webp',
            );
        }
        DB::table('blog_seos')->insert([
            'blog_id' => self::A_DRAFT_WITH_A_SEO_ROW,
            'title' => 'A draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('storages');
        $this->dropBlogSchema();
        if ($this->madeBusinessSettings) {
            Schema::dropIfExists('business_settings');
        }
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private bool $madeBusinessSettings = false;

    // ---- the status switch on the post list ----

    public function test_the_status_switch_refuses_a_post_this_screen_has_no_row_for(): void
    {
        $response = $this->theBlogScreens()->updateBlogStatus(
            Request::create('/', 'POST', ['status' => 1]),
            self::NO_SUCH_POST,
        );

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(0, $response->getData(true)['status'] ?? null, 'the switch reported a post it never found as changed');
        $this->assertSame(translate('Blog_not_found'), $response->getData(true)['message'] ?? null);
    }

    public function test_the_status_switch_still_turns_a_post_off(): void
    {
        $response = $this->theBlogScreens()->updateBlogStatus(
            Request::create('/', 'POST', ['status' => 0]),
            self::A_PUBLISHED_POST,
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::INACTIVE, $this->statusOf(self::A_PUBLISHED_POST));
    }

    public function test_the_status_switch_still_turns_a_post_on(): void
    {
        $this->theBlogScreens()->updateBlogStatus(Request::create('/', 'POST', ['status' => 1]), self::A_DRAFT_WITH_NO_SEO_ROW);

        $this->assertSame(self::ACTIVE, $this->statusOf(self::A_DRAFT_WITH_NO_SEO_ROW));
    }

    // ---- the two edit forms ----

    public function test_the_edit_form_refuses_a_post_this_screen_has_no_row_for(): void
    {
        $response = $this->theBlogScreens()->getUpdateView(Request::create('/', 'GET', ['id' => self::NO_SUCH_POST]));

        $this->assertInstanceOf(RedirectResponse::class, $response, 'the view was handed a null post, which is the 500 on its line 18');
        $this->assertSame(route('admin.blog.view'), $response->getTargetUrl());
        $this->assertNotSame([], $this->flashedMessages(), 'the operator was sent away with nothing to say why');
    }

    public function test_the_edit_form_still_opens_a_post_with_its_own_row(): void
    {
        $response = $this->theBlogScreens()->getUpdateView(Request::create('/', 'GET', ['id' => self::A_PUBLISHED_POST]));

        $this->assertInstanceOf(ViewContract::class, $response);
        $this->assertSame(self::A_PUBLISHED_POST, (int) $response->getData()['blog']->id);
    }

    public function test_the_draft_edit_form_refuses_a_post_this_screen_has_no_row_for(): void
    {
        $response = $this->theBlogScreens()->draftEdit(self::NO_SUCH_POST);

        $this->assertInstanceOf(RedirectResponse::class, $response, 'the view was handed a null post, which is the 500 on its line 18');
        $this->assertSame(route('admin.blog.view'), $response->getTargetUrl());
        $this->assertNotSame([], $this->flashedMessages());
    }

    public function test_the_draft_edit_form_still_opens_a_draft_with_its_own_row(): void
    {
        $response = $this->theBlogScreens()->draftEdit(self::A_DRAFT_WITH_NO_SEO_ROW);

        $this->assertInstanceOf(ViewContract::class, $response);
        $this->assertSame(self::A_DRAFT_WITH_NO_SEO_ROW, (int) $response->getData()['blog']->id);
    }

    // ---- clearing a draft ----

    /** @return array<string, array{int}> the two drafts: one with a `blog_seos` row and one without */
    public static function draftsToClear(): array
    {
        return [
            'a draft with no seo row' => [self::A_DRAFT_WITH_NO_SEO_ROW],
            'a draft with a seo row' => [self::A_DRAFT_WITH_A_SEO_ROW],
        ];
    }

    #[DataProvider('draftsToClear')]
    public function test_clearing_an_unpublished_draft_removes_the_post_whether_or_not_it_has_a_seo_row(int $draft): void
    {
        $response = $this->theBlogScreens()->update($this->aClearDraftRequest($draft));

        $this->assertSame(1, $response->getData(true)['status'] ?? null);
        $this->assertNull(DB::table('blogs')->where('id', $draft)->first(), 'the draft was not removed');
        $this->assertNull(DB::table('blog_seos')->where('blog_id', $draft)->first(), 'the seo row outlived the post it belongs to');
    }

    // ---- the three category writes ----

    public function test_the_category_rename_refuses_a_category_this_screen_has_no_row_for(): void
    {
        $response = $this->theCategoryScreens()->update($this->aCategoryUpdateRequest(self::NO_SUCH_CATEGORY, 'Renamed'));

        $this->assertSame(0, $response->getData(true)['status'] ?? null, 'the rename reported a category it never found as renamed');
        $this->assertSame(translate('category_not_found'), $response->getData(true)['message'] ?? null);
    }

    public function test_the_category_rename_still_renames_a_category_that_is_there(): void
    {
        $this->theCategoryScreens()->update($this->aCategoryUpdateRequest(self::A_CATEGORY, 'Wellbeing'));

        $this->assertSame('Wellbeing', DB::table('blog_categories')->where('id', self::A_CATEGORY)->value('name'));
    }

    public function test_the_category_switch_refuses_a_category_this_screen_has_no_row_for(): void
    {
        $response = $this->theCategoryScreens()->updateStatus(
            Request::create('/', 'GET', ['category_id' => self::NO_SUCH_CATEGORY, 'status' => 0]),
        );

        $this->assertSame(0, $response->getData(true)['status'] ?? null, 'the switch reported a category it never found as changed');
        $this->assertSame(translate('category_not_found'), $response->getData(true)['message'] ?? null);
    }

    public function test_the_category_switch_still_turns_a_category_off(): void
    {
        $this->theCategoryScreens()->updateStatus(
            Request::create('/', 'GET', ['category_id' => self::A_CATEGORY, 'status' => 0]),
        );

        $this->assertSame(self::INACTIVE, (int) DB::table('blog_categories')->where('id', self::A_CATEGORY)->value('status'));
    }

    public function test_the_category_delete_refuses_a_category_this_screen_has_no_row_for(): void
    {
        $before = DB::table('blog_categories')->count();

        $response = $this->theCategoryScreens()->deleteCategory(
            Request::create('/', 'DELETE', ['category_id' => self::NO_SUCH_CATEGORY]),
        );

        $this->assertSame(0, $response->getData(true)['status'] ?? null, 'the delete reported a category it never found as deleted');
        $this->assertSame($before, DB::table('blog_categories')->count());
    }

    public function test_the_category_delete_still_removes_a_category_that_is_there(): void
    {
        $this->theCategoryScreens()->deleteCategory(
            Request::create('/', 'DELETE', ['category_id' => self::A_CATEGORY]),
        );

        $this->assertNull(DB::table('blog_categories')->where('id', self::A_CATEGORY)->first());
    }

    // ---- adding a category at all ----

    public function test_adding_a_category_writes_the_slug_the_table_refuses_to_leave_empty(): void
    {
        $this->theCategoryScreens()->add($this->aCategoryAddRequest('Nutrition'));

        $written = DB::table('blog_categories')->where('name', 'Nutrition')->first();
        $this->assertNotNull($written, 'the category was not written at all');
        $this->assertNotSame('', (string) $written->slug, 'the slug the service built was dropped by $fillable');
        $this->assertSame(self::ACTIVE, (int) $written->status, 'the status the service set was dropped by $fillable');
    }

    // ---- the world ----

    /**
     * The controllers are called directly. `$this->middleware(...)` is applied by the router rather than by `app()`, and no
     * method under test reads `auth()`: what these cases are about is the lookup, not who made it.
     */
    private function theBlogScreens(): BlogController
    {
        return app(BlogController::class);
    }

    private function theCategoryScreens(): BlogCategoryController
    {
        return app(BlogCategoryController::class);
    }

    private function aClearDraftRequest(int $id): BlogUpdateRequest
    {
        // `title` and `description` are `required|array` and the draft-edit form carries both boxes, so the clear-draft
        // button posts them whatever the operator typed. They are not optional on this route.
        return $this->aValidated(BlogUpdateRequest::class, [
            'id' => $id,
            'clear_draft' => 1,
            'lang' => ['en' => 'en'],
            'title' => ['en' => 'A draft nobody published'],
            'description' => ['en' => 'Its body.'],
        ]);
    }

    private function aCategoryUpdateRequest(int $id, string $name): BlogCategoryUpdateRequest
    {
        return $this->aValidated(BlogCategoryUpdateRequest::class, [
            'id' => $id,
            'lang' => ['en' => 'en'],
            'name' => ['en' => $name],
        ]);
    }

    private function aCategoryAddRequest(string $name): BlogCategoryAddRequest
    {
        return $this->aValidated(BlogCategoryAddRequest::class, [
            'lang' => ['en' => 'en'],
            'name' => ['en' => $name],
        ]);
    }

    /**
     * A form request built and run through its own rules, so a case cannot pass on a payload the real route would refuse.
     *
     * @template T of \Illuminate\Foundation\Http\FormRequest
     * @param class-string<T> $class
     * @param array<string, mixed> $payload
     * @return T
     */
    private function aValidated(string $class, array $payload): mixed
    {
        /** @var \Illuminate\Foundation\Http\FormRequest $request */
        $request = $class::create('/', 'POST', $payload);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return $request;
    }

    private function statusOf(int $id): ?int
    {
        $row = DB::table('blogs')->where('id', $id)->first();

        return $row ? (int) $row->status : null;
    }

    public function test_a_post_without_a_draft_opens_as_the_post_itself(): void
    {
        $answer = app(BlogController::class)->draftEdit(self::A_PUBLISHED_POST);

        self::assertSame(route('admin.blog.edit', ['id' => self::A_PUBLISHED_POST]), $answer->getTargetUrl());
    }

    /** @return array<int, string> */
    private function flashedMessages(): array
    {
        return array_map(
            static fn ($flashed) => is_array($flashed) ? ($flashed['message'] ?? '') : (string) $flashed,
            array_merge(
                (array) session('toastr::messages'),
                (array) session('toaster-magic::messages'),
            ),
        );
    }

    /**
     * `translate()` asks `getWebConfig()` for the active locale, which reads `business_settings`. That table has no create
     * migration, so a class that dropped one it did not make would take it from every class after it in the same process.
     */
    private function buildBusinessSettingsUnlessTheyAreThere(): void
    {
        if (Schema::hasTable('business_settings')) {
            return;
        }

        $this->madeBusinessSettings = true;
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }
}
