<?php

namespace Tests\Feature\Storefront;

use App\Models\Redirect;
use App\Services\Seo\RedirectResolverService;
use App\Services\Seo\SlugRedirectSuggester;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OpensOneOfEachPage;
use Tests\TestCase;

/**
 * A page that is given another name is found at the address it had: the panel's own save leaves a 301 behind, and the visitor who follows an old link
 * comes to the page. Every rename here is sent through the panel's real controller and every address is opened through the real middleware, because the
 * rule used to be written away from an address the page never had and each half looked right on its own (WEB-04, MIS-24, WEB-05, WEB-18).
 */
class ARenamedPageIsFoundAtItsOldAddressTest extends TestCase
{
    use OpensOneOfEachPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTheShopOfOneOfEach();
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->tearDownTheShopOfOneOfEach();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: string, 3: string}> what is sent to the panel, the old address and the new one */
    public static function renames(): array
    {
        $name = static fn (int $id, string $word, int $position): array => ['id' => $id, 'name' => [$word], 'lang' => ['en'], 'priority' => 0, 'position' => $position];

        return [
            'a category' => ['/admin/category/update', $name(10, 'Lights', 0), '/category/lamps', '/category/lights'],
            'a category of the second level' => ['/admin/sub-category/update/11', $name(11, 'Desk lights', 1), '/category/desk-lamps', '/category/desk-lights'],
            'a category of the third level' => ['/admin/sub-sub-category/update/12', $name(12, 'Small lights', 2), '/category/small-desk-lamps', '/category/small-lights'],
            'a page of the shop' => ['/admin/pages-and-media/update', ['id' => 7, 'slug' => 'how-we-ship', 'title' => 'How we deliver', 'description' => 'Within a day', 'status' => 1], '/business-page/how-we-ship', '/business-page/how-we-deliver'],
        ];
    }

    #[DataProvider('renames')]
    public function test_the_old_address_of_a_renamed_page_leads_to_the_page(string $panel, array $sent, string $old, string $new): void
    {
        $this->get($old)->assertOk();
        $this->sentByThePanel(address: $panel, data: $sent);

        $this->get($old)->assertStatus(301)->assertRedirect(self::HOST . $new);
        $this->get($new)->assertOk();
    }

    public function test_the_old_address_of_a_renamed_article_leads_to_it(): void
    {
        $id = DB::table('blogs')->where('slug', 'first-post')->value('id');
        $this->sentByThePanel(address: '/admin/blog/update', data: [
            'id' => $id, 'title' => ['en' => 'Another name'], 'description' => ['en' => 'Words'], 'lang' => ['en' => 'en'], 'blog_category' => 1, 'writer' => 'Somebody',
        ])->assertJson(['status' => 1]);
        $slug = DB::table('blogs')->where('id', $id)->value('slug');

        $this->assertStringStartsWith('another-name-', $slug);
        $this->get('/blog/first-post')->assertStatus(301)->assertRedirect(self::HOST . "/blog/{$slug}");
    }

    public function test_a_name_changed_and_changed_back_leaves_both_addresses_leading_to_the_page(): void
    {
        $rename = fn (string $old, string $new) => app(SlugRedirectSuggester::class)->suggest(entityType: 'category', oldSlug: $old, newSlug: $new);
        $rename('lamps', 'lights');
        $rename('lights', 'lamps');

        $this->get('/category/lamps')->assertOk();
        $this->get('/category/lights')->assertStatus(301)->assertRedirect(self::HOST . '/category/lamps');
    }

    public function test_a_rule_a_person_wrote_is_neither_replaced_nor_taken_back(): void
    {
        $this->aRuleOf(market: null, from: '/category/lamps', to: '/brands');
        $this->aRuleOf(market: null, from: '/category/lights', to: '/products');

        $this->assertNull(app(SlugRedirectSuggester::class)->suggest(entityType: 'category', oldSlug: 'lamps', newSlug: 'lights'));
        $this->assertSame(['/brands', '/products'], DB::table('redirects')->orderBy('id')->pluck('to_path')->all());
    }

    /** A category is one thing in every market, and the rules are read market by market. */
    public function test_a_renamed_category_is_found_at_its_old_address_in_every_open_market(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.paths.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        app(StorefrontMarketRows::class)->forget();
        app(SlugRedirectSuggester::class)->suggest(entityType: 'category', oldSlug: 'old-lamps', newSlug: 'lamps');

        $this->get('/category/old-lamps')->assertStatus(301)->assertRedirect(self::HOST . '/category/lamps');
        $this->get('/kw/category/old-lamps')->assertStatus(301)->assertRedirect(self::HOST . '/kw/category/lamps');
    }

    public function test_the_rules_that_never_worked_are_given_the_address_a_category_has(): void
    {
        $byTheSystem = $this->aRuleOf(market: null, from: '/products?category_id=old-lamps', to: '/products?category_id=lamps');
        DB::table('redirects')->where('id', $byTheSystem)->update(['created_by_type' => 'system']);
        $byAPerson = $this->aRuleOf(market: null, from: '/products?category_id=5', to: '/category/lamps');
        $migration = require database_path('migrations/2027_05_05_100000_lead_the_old_address_of_a_category_to_its_page.php');

        $migration->up();
        $migration->up();

        $this->get('/category/old-lamps')->assertStatus(301)->assertRedirect(self::HOST . '/category/lamps');
        $this->assertSame('/products?category_id=5', DB::table('redirects')->where('id', $byAPerson)->value('from_path'));

        $migration->down();
        $this->assertSame('/products?category_id=old-lamps', DB::table('redirects')->where('id', $byTheSystem)->value('from_path'));
    }

    /** The words of a rule's question are compared, and what the address asks beside them is not: a link from a letter carries words of its own. */
    public function test_a_rule_with_a_question_moves_that_address_alone(): void
    {
        $this->sentByThePanel(address: '/admin/seo-settings/redirects/store', data: ['from_path' => 'products/?tag=old', 'to_path' => '/category/lamps', 'is_active' => 1]);
        $this->assertSame('/products?tag=old', DB::table('redirects')->value('from_path'));

        $this->get('/products')->assertOk();
        $this->get('/products?tag=new')->assertOk();
        $this->get('/products?tag=old&utm_source=letter')->assertStatus(301)->assertRedirect(self::HOST . '/category/lamps');
        $this->assertSame(1, (int) DB::table('redirects')->value('hits'), 'the panel says how often a rule was followed');
    }

    public function test_the_rule_that_says_more_goes_first_and_none_leads_in_a_circle(): void
    {
        $rule = static fn (string $from, string $to): array => ['from_path' => $from, 'to_path' => $to];
        $resolver = new RedirectResolverService();
        $rules = [$rule('/products?tag=a', '/tag-a'), $rule('/products', '/all'), $rule('/list?page=1', '/list')];

        $this->assertSame('/tag-a', $resolver->resolve('/products?tag=a', $rules)['to']);
        $this->assertSame('/all', $resolver->resolve('/products?tag=b', $rules)['to']);
        $this->assertSame('/list', $resolver->resolve('/list?page=1', $rules)['to']);
        $this->assertNull($resolver->resolve('/list', $rules));
        $this->assertNull($resolver->resolve('/list?page=1', [$rule('/list', '/list?page=1')]));

        $this->aRuleOf(market: null, from: '/products?tag=a', to: '/products?tag=b');
        $this->aRuleOf(market: null, from: '/products?tag=b', to: '/products?tag=a');
        Cache::forget(Redirect::ACTIVE_CACHE_KEY);
        $this->get('/products?tag=a')->assertOk();
    }
}
