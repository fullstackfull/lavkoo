<?php

namespace Tests\Support;

use App\Models\Redirect;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

/**
 * A small shop with one page of every kind, opened as a visitor and as a search engine opens it ({@see OpensRealWebsitePages}): a department with two
 * levels below it, a brand, a product with a shop that sells it, a post and a page of the shop's own. The markets are off, which is how the platform
 * ships; a test that asks about a market switches it on before the page is opened.
 */
trait OpensOneOfEachPage
{
    use BuildsSeoRedirectRules;
    use OpensRealWebsitePages;

    private const HOST = 'https://lavkoo.test';

    protected function setUpTheShopOfOneOfEach(): void
    {
        config(['app.url' => self::HOST]);
        $this->app['url']->forceRootUrl(self::HOST);
        $this->app['url']->forceScheme('https');

        $this->buildTheWebsite();
        $this->buildTheRedirectTable();
        Schema::dropIfExists('seo_meta_info');
        (require database_path('migrations/2025_11_06_185319_create_seo_meta_table.php'))->up();
        foreach (['tax_additional_setups' => ['system_tax_setup_id', 'is_active'], 'taxables' => ['taxable_type', 'taxable_id', 'tax_id', 'system_tax_setup_id']] as $table => $columns) {
            if (!Schema::hasTable($table)) {
                Schema::create($table, static function (Blueprint $rows) use ($columns): void {
                    $rows->id();
                    array_map(static fn (string $column) => $rows->string($column)->nullable(), $columns);
                    $rows->timestamps();
                });
            }
        }

        Schema::table('categories', static function (Blueprint $table): void {
            foreach (array_diff(['icon', 'mobile_icon', 'icon_storage_type'], Schema::getColumnListing('categories')) as $column) {
                $table->string($column)->nullable();
            }
        });

        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Lamps', 'slug' => 'lamps', 'parent_id' => 0, 'position' => 0, 'priority' => 0],
            ['id' => 11, 'name' => 'Desk lamps', 'slug' => 'desk-lamps', 'parent_id' => 10, 'position' => 1, 'priority' => 0],
            ['id' => 12, 'name' => 'Small desk lamps', 'slug' => 'small-desk-lamps', 'parent_id' => 11, 'position' => 2, 'priority' => 0],
        ]);
        DB::table('brands')->insert(['id' => 1, 'name' => 'Care', 'slug' => 'care', 'status' => 1]);
        DB::table('business_pages')->insert(['id' => 7, 'title' => 'How we ship', 'slug' => 'how-we-ship', 'description' => '<p>Every parcel leaves within a day.</p>', 'status' => 1, 'default_status' => 0]);
        $this->insertBlogCategory(id: 1, name: 'News');
        $this->insertBlogPost(slug: 'first-post', status: 1, isPublished: 1, title: 'First post', categoryId: 1);
        DB::table('sellers')->insert(['id' => 5, 'status' => 'approved']);
        DB::table('shops')->insert(['id' => 5, 'seller_id' => 5, 'author_type' => 'seller', 'name' => 'Rose House', 'slug' => 'rose-house']);
        $this->insertProduct(id: 1, name: 'Reading lamp', category: 10, subCategory: 11, extra: [
            'slug' => 'reading-lamp', 'unit_price' => 10, 'current_stock' => 5, 'brand_id' => 1, 'details' => '<p>A warm light for a long book.</p>',
        ]);
    }

    protected function tearDownTheShopOfOneOfEach(): void
    {
        $this->dropTheWebsite();
        array_map(Schema::dropIfExists(...), ['redirects', 'tax_additional_setups', 'taxables']);
        Cache::flush();
    }

    /** What the panel sends, without the doors of the panel, which are other tests' subject. */
    protected function sentByThePanel(string $address, array $data): TestResponse
    {
        $this->withoutMiddleware();

        try {
            $answer = $this->post($address, $data)->assertSessionHasNoErrors();
            $this->assertLessThan(400, $answer->getStatusCode(), $address . " " . $answer->exception?->getMessage());

            return $answer;
        } finally {
            $this->withMiddleware();
            Cache::forget(Redirect::ACTIVE_CACHE_KEY);
        }
    }

    /** @return list<string> */
    protected function canonicalsOf(TestResponse $page): array
    {
        preg_match_all('/<link\s+rel="canonical"\s+href="([^"]*)"/', $page->getContent(), $found);

        return array_map(html_entity_decode(...), $found[1]);
    }

    /** @return array<string, string> language tag => address, in the order the page gives them */
    protected function alternatesOf(TestResponse $page): array
    {
        preg_match_all('/<link\s+rel="alternate"\s+hreflang="([^"]*)"\s+href="([^"]*)"/', $page->getContent(), $found);

        return array_combine($found[1], array_map(html_entity_decode(...), $found[2]));
    }

    /** @return list<string> every value the head gives this word, however many times it is said */
    protected function saidInTheHead(TestResponse $page, string $word): array
    {
        preg_match_all('/<meta\s+(?:name|property)="' . preg_quote($word, '/') . '"\s+content="([^"]*)"/', $page->getContent(), $found);

        return array_map(html_entity_decode(...), $found[1]);
    }

    /** @return list<array<string, mixed>> what the page tells a machine, each block read */
    protected function structuredDataOf(TestResponse $page): array
    {
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $page->getContent(), $found);

        return array_map(static fn (string $json): array => json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR), $found[1]);
    }
}
