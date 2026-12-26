<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Admin\Settings\PagesController;
use App\Http\Requests\Admin\BusinessPageAddRequest;
use App\Http\Requests\Admin\BusinessPageUpdateRequest;
use App\Models\BusinessPage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\BuildsBusinessPages;
use Tests\TestCase;

/** The list of the policy pages used to delete every later page of an address when somebody opened it. That is the work of a migration, which loses no text. */
final class OpeningTheListOfPagesDeletesNothingTest extends TestCase
{
    use BuildsBusinessPages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildBusinessPageTables();
        Schema::table('business_pages', static fn(Blueprint $table) => $table->dropUnique(['slug']));
    }

    public function test_opening_the_list_leaves_every_page_in_place(): void
    {
        $this->writeThePolicyThreeTimes();

        $this->openTheList();

        $this->assertSame(3, BusinessPage::query()->where('slug', 'privacy-policy')->count());
    }

    public function test_a_search_that_finds_nothing_writes_no_page(): void
    {
        $this->insertBusinessPage(slug: 'our-own-page', status: 1, title: 'Our own page');

        $this->openTheList(search: 'nothing is called this');

        $this->assertSame(['our-own-page'], BusinessPage::query()->pluck('slug')->all());
    }

    public function test_the_migration_keeps_the_page_customers_read_and_every_text_somebody_wrote(): void
    {
        $this->writeThePolicyThreeTimes();

        $migration = require database_path('migrations/2027_03_26_100000_keep_one_page_of_each_platform_policy.php');
        $migration->up();
        $migration->up();

        $this->assertSame([
            [1, 'privacy-policy', 'the text customers read', 1],
            [3, 'privacy-policy-copy-3', 'another text somebody wrote', 0],
        ], DB::table('business_pages')->orderBy('id')->get()->map(static fn(object $page): array => [$page->id, $page->slug, $page->description, (int) $page->status])->all());
    }

    public function test_the_text_of_an_old_installation_becomes_its_page_before_the_old_setting_goes(): void
    {
        DB::table('business_settings')->insert(['type' => 'about_us', 'value' => 'who we are']);

        $this->openTheList();

        $this->assertSame('who we are', BusinessPage::query()->where('slug', 'about-us')->value('description'));
        $this->assertSame(7, BusinessPage::query()->count());
    }

    public function test_a_page_whose_title_makes_the_address_of_another_page_is_refused(): void
    {
        $this->insertBusinessPage(slug: 'privacy-policy', status: 1, title: 'Privacy policy');
        $this->insertBusinessPage(slug: 'our-own-page', status: 1, title: 'Our own page');
        $page = ['title' => 'Privacy policy!', 'description' => 'a text'];

        $this->assertSame(['slug'], $this->refusedFieldsOf(BusinessPageAddRequest::class, $page));
        $this->assertSame(['slug'], $this->refusedFieldsOf(BusinessPageUpdateRequest::class, $page + ['id' => 2, 'slug' => 'our-own-page']));
        $this->assertSame([], $this->refusedFieldsOf(BusinessPageUpdateRequest::class, $page + ['id' => 1, 'slug' => 'privacy-policy']));
        $this->assertSame([], $this->refusedFieldsOf(BusinessPageAddRequest::class, ['title' => 'Gift guide'] + $page));
    }

    /** @return list<string> */
    private function refusedFieldsOf(string $request, array $input): array
    {
        try {
            $form = $request::create('/', 'POST', $input)->setContainer($this->app)->setRedirector($this->app['redirect']);
            $form->validateResolved();
        } catch (ValidationException $refused) {
            return array_keys($refused->errors());
        }

        return [];
    }

    private function writeThePolicyThreeTimes(): void
    {
        foreach (['the text customers read', 'the text customers read', 'another text somebody wrote'] as $text) {
            $this->insertBusinessPage(slug: 'privacy-policy', status: 1, title: 'Privacy policy');
            DB::table('business_pages')->where('id', DB::table('business_pages')->max('id'))->update(['description' => $text]);
        }
    }

    private function openTheList(string $search = ''): void
    {
        $request = Request::create('/admin/pages-and-media/list', parameters: array_filter(['search' => $search]));
        $this->app->instance('request', $request);
        app(PagesController::class)->index(request: $request);
    }
}
