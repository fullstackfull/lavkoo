<?php

namespace Tests\Feature\Blog;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\app\Http\Controllers\Admin\BlogController;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Services\Frontend\FrontendBlogService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsBlogSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The writer, the shelf and the day of a draft were written as JSON within JSON, and the preview found none of them. */
class APreviewShowsTheDraftThatWasSavedTest extends TestCase
{
    use BuildsBlogSchema;
    use RestoresLanguageFiles;

    private const DRAFT = ['title' => 'A new title', 'description' => '<p>New</p>', 'category_id' => 7, 'writer' => 'Another writer', 'publish_date' => '2026-12-20'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberLanguageFiles();
        Schema::create('business_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        $this->buildBlogSchema();
        $this->insertBlogCategory(id: 7, name: 'Hair');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function asItIsKept(): array
    {
        return ['written once' => [json_encode(self::DRAFT)], 'as it was written before' => [json_encode(json_encode(self::DRAFT))]];
    }

    #[DataProvider('asItIsKept')]
    public function test_the_preview_reads_the_draft(string $kept): void
    {
        $post = Blog::withoutGlobalScopes()->findOrFail($this->insertBlogPost(slug: 'a-post', status: 1, isPublished: 1, title: 'A title', draftData: $kept, isDraft: 1));

        $shown = app(FrontendBlogService::class)->withDraftApplied(blogData: $post);

        self::assertSame(['A new title', 'Another writer', 'Hair'], [$shown->title, $shown->writer, $shown->category->name]);
    }

    #[DataProvider('nothingKept')]
    public function test_a_post_without_a_draft_is_previewed_as_it_is(?string $kept): void
    {
        $post = Blog::withoutGlobalScopes()->findOrFail($this->insertBlogPost(slug: 'a-post', status: 1, isPublished: 1, title: 'A title', draftData: $kept));

        self::assertSame(['A title', 'Writer'], [app(FrontendBlogService::class)->withDraftApplied(blogData: $post)->title, $post->writer]);
    }

    /** @return array<string, array{string|null}> */
    public static function nothingKept(): array
    {
        return ['nothing' => [null], 'a list without a word' => ['[]'], 'the same as it was written before' => ['"[]"']];
    }

    public function test_a_draft_is_written_once(): void
    {
        $id = $this->insertBlogPost(slug: 'a-post', status: 1, isPublished: 0, title: 'A title');
        $draft = app(BlogController::class)->getDraftData(request: ['is_draft' => 1, 'title' => ['en' => 'T'], 'description' => ['en' => 'D'], 'blog_category' => 7, 'writer' => 'W', 'publish_date' => null]);
        Blog::withoutGlobalScopes()->findOrFail($id)->update(['draft_data' => $draft]);

        self::assertSame('W', json_decode((string) Blog::withoutGlobalScopes()->findOrFail($id)->getRawOriginal('draft_data'), associative: true)['writer']);
    }
}
