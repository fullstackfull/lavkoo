<?php

namespace Tests\Feature\Blog;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Models\BlogCategory;
use Modules\Blog\app\Services\WhichArticleComesFirst;
use Modules\Blog\app\Traits\BlogCategoryTrait;
use Modules\Blog\app\Traits\BlogTrait;
use Tests\Support\BuildsBlogSchema;
use Tests\TestCase;

/** The page that asks which article comes first shows the first page of the blog beside the question; what it shows has to be what the shop then does. */
class TheOrderShownIsTheOrderOfTheShopTest extends TestCase
{
    use BlogCategoryTrait;
    use BlogTrait;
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

        foreach (['Skin care', 'hair', 'Gifts'] as $at => $name) {
            $this->insertBlogCategory(id: $at + 1, name: $name);
        }
        BlogCategory::query()->where('id', 2)->update(['click_count' => 9]);
        foreach (['Step 10', 'step 2', 'A rose', 'winter', 'Zest', 'balm', 'Clay', 'Dew', 'Eye'] as $at => $title) {
            $id = $this->insertBlogPost(slug: "post-{$at}", status: 1, isPublished: 1, title: $title, categoryId: 1);
            DB::table('blogs')->where('id', $id)->update(['click_count' => ($at * 7) % 10]);
        }
        $this->insertBlogPost(slug: 'never-out', status: 1, isPublished: 0, title: 'AAA never out', isDraft: 1);
        $this->insertBlogPost(slug: 'taken-off', status: 0, isPublished: 1, title: 'AAA taken off');
    }

    public function test_every_order_shown_is_the_one_the_shop_makes(): void
    {
        foreach (['house', 'most_clicked', 'a_to_z', 'z_to_a'] as $order) {
            foreach (['blog_list_priority', 'blog_category_list_priority'] as $setting) {
                DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => json_encode([
                    'custom_sorting_status' => (int) ($order !== 'house'), 'sort_by' => $order === 'house' ? 'most_clicked' : $order, 'default_sorting_status' => (int) ($order === 'house'),
                ])]);
            }
            Cache::flush();
            $inTheShop = $this->getPriorityWiseBlogQuery(query: Blog::active()->where('is_published', 1), dataLimit: 'all')->pluck('id')->take(WhichArticleComesFirst::ON_THE_FIRST_PAGE);
            $overThem = $this->getPriorityWiseBlogCategoryQuery(query: BlogCategory::active()->orderBy('click_count', 'desc'))->pluck('id');

            $this->assertSame($inTheShop->values()->all(), $this->shown(answer: WhichArticleComesFirst::articles(), order: $order), "articles, {$order}");
            $this->assertSame($overThem->values()->all(), $this->shown(answer: WhichArticleComesFirst::categories(), order: $order), "categories, {$order}");
        }
        $this->assertSame(9, WhichArticleComesFirst::articles()['all']);
    }

    private function shown(array $answer, string $order): array
    {
        return $answer['first']->filter(fn(array $line): bool => $line['places'][$order] <= WhichArticleComesFirst::ON_THE_FIRST_PAGE)
            ->sortBy("places.{$order}")->map(fn(array $line): int => $line['thing']->id)->values()->all();
    }
}
