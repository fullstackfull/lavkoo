<?php

namespace Tests\Feature\Blog;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Models\BlogCategory;
use Modules\Blog\app\Services\WhatIsInTheMagazine;
use Tests\Support\BuildsBlogSchema;
use Tests\TestCase;

/**
 * The contents of the blog list are a filter of the same list, so what they count has to be what a press on them shows.
 */
class TheMagazineIsCountedAndSearchedTest extends TestCase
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

        DB::table('blog_categories')->insert(['id' => 1, 'name' => 'Skin care', 'slug' => 'skin-care']);
        $this->write(title: 'Read a label', reads: 12, published: 1, shown: 1, days: 3, category: 1);
        $this->write(title: 'Creams for the winter', reads: 40, published: 1, shown: 1, days: 9, draft: 1);
        $this->write(title: 'Old offers', reads: 5, published: 1, shown: 0, days: 1);
        $this->write(title: 'Not finished', reads: 0, published: 0, shown: 1, days: 0, draft: 1, writer: 'Lina');
    }

    public function test_a_state_counts_what_it_shows(): void
    {
        $counted = WhatIsInTheMagazine::count();

        foreach (WhatIsInTheMagazine::ALL as $state) {
            $this->assertSame($counted[$state], WhatIsInTheMagazine::narrow(articles: Blog::query(), state: $state)->count(), $state);
        }
        $this->assertSame(['shown' => 2, 'hidden' => 1, 'drafts' => 2, 'all' => 4, 'reads' => 57, 'most' => 40], $counted);
        $this->assertSame(4, WhatIsInTheMagazine::narrow(articles: Blog::query(), state: null)->count());
    }

    public function test_the_magazine_opens_at_the_newest_article_a_reader_can_see(): void
    {
        $this->assertSame('Read a label', WhatIsInTheMagazine::newest()->getRawOriginal('title'));

        Blog::query()->update(['status' => 0]);

        $this->assertNull(WhatIsInTheMagazine::newest());
    }

    public function test_an_article_is_found_by_its_title_in_any_language_its_writer_and_its_category(): void
    {
        DB::table('blog_translations')->insert(['translation_type' => Blog::class, 'translation_id' => 2, 'locale' => 'sa', 'key' => 'title', 'value' => 'كريمات الشتاء']);
        DB::table('blog_translations')->insert(['translation_type' => BlogCategory::class, 'translation_id' => 1, 'locale' => 'sa', 'key' => 'name', 'value' => 'العناية بالبشرة']);

        foreach (['label' => [1], 'الشتاء' => [2], 'Lina' => [4], 'Skin' => [1], 'بالبشرة' => [1], 'nowhere' => [], '' => [1, 2, 3, 4]] as $words => $found) {
            $this->assertSame($found, WhatIsInTheMagazine::search(articles: Blog::query(), words: (string) $words)->orderBy('id')->pluck('id')->all(), (string) $words);
        }
    }

    public function test_the_list_can_be_ordered_by_how_often_an_article_is_read(): void
    {
        $order = WhatIsInTheMagazine::order(request: Request::create('/', 'GET', ['sorted' => '-reads']));

        $this->assertSame([2, 1, 3, 4], $order->of(rows: Blog::query())->pluck('id')->all());
    }

    private function write(string $title, int $reads, int $published, int $shown, int $days, int $draft = 0, ?int $category = null, ?string $writer = null): void
    {
        DB::table('blogs')->insert([
            'slug' => str($title)->slug(), 'readable_id' => (string) (1001 + DB::table('blogs')->count()), 'category_id' => $category, 'writer' => $writer, 'title' => $title, 'description' => '<p>Words.</p>',
            'publish_date' => now()->subDays($days), 'is_published' => $published, 'status' => $shown, 'is_draft' => $draft, 'click_count' => $reads, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
