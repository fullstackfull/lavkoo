<?php

namespace Tests\Feature\Blog;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Services\WhatLiesOnTheDesk;
use Tests\Support\BuildsBlogSchema;
use Tests\TestCase;

/**
 * What a writer finds on the sheet is what gets saved when nothing is touched, so an article opened and saved again has to come back the same.
 */
class TheDeskHoldsWhatWasWrittenTest extends TestCase
{
    use BuildsBlogSchema;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['blog_seos', 'blog_translations', 'blogs', 'blog_categories', 'business_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        $this->buildBlogSchema();
        $this->app->instance('request', Request::create('/admin/blog/edit'));
        Storage::fake('public');
    }

    public function test_a_new_sheet_is_blank_in_every_language(): void
    {
        $desk = WhatLiesOnTheDesk::of(blog: null, languages: ['en', 'sa']);

        $this->assertSame(['en' => ['title' => '', 'description' => ''], 'sa' => ['title' => '', 'description' => '']], $desk['words']);
        $this->assertSame(now()->format('Y-m-d'), $desk['date']);
        $this->assertSame([null, null, null, false], [$desk['cover'], $desk['writer'], $desk['category'], $desk['isShown']]);
    }

    public function test_an_article_is_laid_down_as_readers_have_it_even_while_a_draft_waits_beside_it(): void
    {
        $desk = WhatLiesOnTheDesk::of(blog: $this->anArticleWithADraft(), languages: ['en', 'sa']);

        $this->assertSame(['title' => 'Read a label', 'description' => '<p>Words.</p>'], $desk['words']['en']);
        $this->assertSame('اقرأ الملصق', $desk['words']['sa']['title']);
        $this->assertSame(['Nour', 1, '2026-12-19', true, true], [$desk['writer'], $desk['category'], $desk['date'], $desk['isShown'], $desk['isDraft']]);
    }

    public function test_a_draft_is_laid_down_in_its_own_words_and_borrows_only_what_it_does_not_say(): void
    {
        $desk = WhatLiesOnTheDesk::of(blog: $this->anArticleWithADraft(), languages: ['en', 'sa'], asDraft: true);

        $this->assertSame(['title' => 'A second thought', 'description' => '<p>Other words.</p>'], $desk['words']['en']);
        $this->assertSame(['title' => 'فكرة ثانية', 'description' => '<p>كلمات.</p>'], $desk['words']['sa']);
        $this->assertSame(['Lina', 2, '2026-12-30'], [$desk['writer'], $desk['category'], $desk['date']]);
    }

    public function test_the_sheet_asks_for_a_picture_as_long_as_there_is_none(): void
    {
        $blog = $this->anArticleWithADraft();
        $this->assertNull(WhatLiesOnTheDesk::of(blog: $blog, languages: ['en'])['cover']);

        Storage::disk('public')->put('blog/image/shown.webp', 'picture');
        Storage::disk('public')->put('blog/image/drafted.webp', 'picture');
        $blog->forceFill(['image' => 'shown.webp', 'draft_image' => 'drafted.webp']);

        $this->assertStringEndsWith('blog/image/shown.webp', WhatLiesOnTheDesk::of(blog: $blog, languages: ['en'])['cover']);
        $this->assertStringEndsWith('blog/image/drafted.webp', WhatLiesOnTheDesk::of(blog: $blog, languages: ['en'], asDraft: true)['cover']);
    }

    public function test_every_category_can_be_chosen_not_only_a_page_of_them(): void
    {
        foreach (range(1, 60) as $number) {
            DB::table('blog_categories')->insert(['name' => "Category $number", 'slug' => "category-$number", 'status' => $number % 2]);
        }

        $this->assertCount(60, WhatLiesOnTheDesk::categories());
    }

    private function anArticleWithADraft(): Blog
    {
        $draft = ['title' => 'A second thought', 'description' => '<p>Other words.</p>', 'category_id' => 2, 'writer' => 'Lina', 'publish_date' => '2026-12-30'];
        $id = DB::table('blogs')->insertGetId([
            'slug' => 'read-a-label', 'readable_id' => '1001', 'category_id' => 1, 'writer' => 'Nour', 'title' => 'Read a label', 'description' => '<p>Words.</p>', 'publish_date' => '2026-12-19 00:00:00',
            'is_published' => 1, 'status' => 1, 'is_draft' => 1, 'draft_data' => json_encode($draft), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([['title', 'اقرأ الملصق', 0], ['description', '<p>كلمات.</p>', 0], ['title', 'فكرة ثانية', 1]] as [$key, $value, $isDraft]) {
            DB::table('blog_translations')->insert(['translation_type' => Blog::class, 'translation_id' => $id, 'locale' => 'sa', 'key' => $key, 'value' => $value, 'is_draft' => $isDraft]);
        }

        return Blog::withoutGlobalScope('translate')->with('translations')->findOrFail($id);
    }
}
