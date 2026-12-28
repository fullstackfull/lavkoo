<?php

namespace Tests\Feature\Blog;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\app\Http\Controllers\Admin\BlogController;
use Modules\Blog\app\Http\Requests\BlogUpdateRequest;
use Tests\Support\BuildsBlogSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * THE SEARCH-ENGINE ROW A DRAFT IS SAVED WITH, WHICH `update()` WROTE FOR NOBODY.
 *
 * `Modules/Blog/app/Http/Controllers/Admin/BlogController::update()` guards the `blog_seos` write with
 *
 *     if (($request->is_draft && !$blog) || (!$request->is_draft && $blog)) {
 *
 * and `$blog` is always truthy there -- the `if (!$blog) return` refusal is four lines above it. So the first arm,
 * `$request->is_draft && !$blog`, can never be true, and the whole condition is `!$request->is_draft`: **saving a draft
 * writes no seo row at all**, however carefully the author filled the meta boxes. They are not told, and publishing the
 * post afterwards writes them, which is why it reads as working.
 *
 * `addBlog()` in the same class writes the row unconditionally, draft or not, and `clearDraft()` deletes
 * `$blog->seoInfo` for an unpublished draft -- both only make sense if a draft has one. The condition is a dead arm, not
 * a rule.
 *
 * WHAT IS DRIVEN HERE: the row, not the wording. Each case saves through the real `BlogUpdateRequest` and reads
 * `blog_seos` back, so a condition that writes for nobody and a condition that writes for everybody are told apart by
 * what is in the table rather than by what the method answered.
 */
class ADraftKeepsTheMetaItWasSavedWithTest extends TestCase
{
    use BuildsBlogSchema;
    use RestoresLanguageFiles;

    private const A_POST = 1;
    private const A_CATEGORY = 1;

    private bool $madeBusinessSettings = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();

        if (!Schema::hasTable('business_settings')) {
            Schema::create('business_settings', function ($table): void {
                $table->id();
                $table->string('type')->nullable();
                $table->longText('value')->nullable();
                $table->timestamps();
            });
            $this->madeBusinessSettings = true;
        }

        $this->buildBlogSchema();

        // Production's shape, from `database/migrations/2024_05_30_101603_create_storages_table.php`:
        // `preparePublishedData()` re-keys this table's rows when the post it publishes was a draft.
        Schema::create('storages', function ($table): void {
            $table->id();
            $table->string('data_type');
            $table->string('data_id', 100)->index();
            $table->string('key')->nullable();
            $table->string('value')->index();
            $table->timestamps();
        });

        $this->insertBlogCategory(id: self::A_CATEGORY, name: 'Health');
        $this->insertBlogPost(
            slug: 'a-post',
            status: 1,
            isPublished: 1,
            title: 'A post',
            categoryId: self::A_CATEGORY,
        );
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

    public function test_saving_a_draft_writes_the_meta_title_and_description_it_carries(): void
    {
        $this->theBlogScreens()->update($this->anUpdate(isDraft: 1, metaTitle: 'A draft title for search'));

        $this->assertSame(
            'A draft title for search',
            $this->storedMetaTitle(),
            'the author filled the meta boxes, saved the draft, and the words were never written anywhere',
        );
    }

    public function test_publishing_a_post_still_writes_its_meta_title_and_description(): void
    {
        $this->theBlogScreens()->update($this->anUpdate(isDraft: 0, metaTitle: 'A published title for search'));

        $this->assertSame('A published title for search', $this->storedMetaTitle());
    }

    public function test_an_update_that_carries_no_meta_field_writes_no_row(): void
    {
        $this->theBlogScreens()->update($this->anUpdate(isDraft: 1, metaTitle: null));

        $this->assertSame(
            0,
            DB::table('blog_seos')->where('blog_id', self::A_POST)->count(),
            'an update that mentioned neither meta field invented a row for the post',
        );
    }

    public function test_a_second_save_updates_the_one_row_rather_than_adding_another(): void
    {
        $this->theBlogScreens()->update($this->anUpdate(isDraft: 1, metaTitle: 'First'));
        $this->theBlogScreens()->update($this->anUpdate(isDraft: 1, metaTitle: 'Second'));

        $this->assertSame(1, DB::table('blog_seos')->where('blog_id', self::A_POST)->count());
        $this->assertSame('Second', $this->storedMetaTitle());
    }

    public function test_a_draft_that_is_not_complete_can_be_thrown_away_but_not_saved(): void
    {
        $asked = fn (array $payload) => tap(BlogUpdateRequest::create('/', 'POST', $payload + ['id' => self::A_POST, 'title' => ['en' => null]]), function (BlogUpdateRequest $request): void {
            $request->setContainer(app())->setRedirector(app('redirect'));
            $request->validateResolved();
        });

        $this->assertSame('1', $asked(['clear_draft' => '1'])->input('clear_draft'));

        $this->expectException(HttpResponseException::class);
        $asked(['clear_draft' => '0']);
    }

    private function storedMetaTitle(): ?string
    {
        return DB::table('blog_seos')->where('blog_id', self::A_POST)->value('title');
    }

    private function theBlogScreens(): BlogController
    {
        return app(BlogController::class);
    }

    private function anUpdate(int $isDraft, ?string $metaTitle): BlogUpdateRequest
    {
        $payload = [
            'id' => self::A_POST,
            'lang' => ['en' => 'en'],
            'title' => ['en' => 'A post'],
            'description' => ['en' => 'Its body.'],
            'blog_category' => self::A_CATEGORY,
            'writer' => 'A writer',
            'is_draft' => $isDraft,
            'page' => 'edit',
        ];

        if ($metaTitle !== null) {
            $payload['meta_title'] = $metaTitle;
            $payload['meta_description'] = 'What the post is about.';
        }

        $request = BlogUpdateRequest::create('/', 'POST', $payload);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return $request;
    }
}
