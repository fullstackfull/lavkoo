<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\Vendor\Product\ProductController as VendorProductController;
use App\Models\Product;
use App\Models\RestockProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Blog\app\Http\Controllers\Admin\BlogController;
use Tests\Support\BuildsBlogSchema;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * One date range, five screens, and three different answers to the same unreadable value.
 *
 * Each of these screens carries a filter that sends two days as one string -- `01/15/2026 - 01/31/2026` -- and each one read it by
 * `explode(' - ', $value)` followed by `$dates[0]` and `$dates[1]`. Read that way, a value the person did not type into the picker
 * crashes in one of two places, and which one depends on the value. Measured against the unmodified code, each through its own route:
 *
 * | value | where it went | now |
 * | --- | --- | --- |
 * | `?...=1` | `InvalidFormatException: Not enough data available to satisfy format`, at the `[0]` parse | unfiltered, or the toast |
 * | `?...=01/15/2026` | `Undefined array key 1`, an `ErrorException` and so a 500, at the `[1]` parse | unfiltered, or the toast |
 *
 * One valid day is the second shape, because `[0]` parses and there is no `[1]`; one unparseable token is the first, because `[0]`
 * throws before `[1]` is ever reached. Three screens had neither guard: `admin/products/export-restock`,
 * `vendor/products/export-restock` and the blog admin list. The two restock LISTS already checked
 * `count($dates) !== 2 || !checkDateFormatInMDY(...)` and refused with a toast, which is why they are the twins the rest are now read
 * like.
 *
 * But the ADMIN list could not show a range at all: its check asks for `m/d/Y` and three lines later it parsed
 * `Carbon::createFromFormat('d M Y', $dates[0])`, which throws `InvalidFormatException: Unexpected data found. Trailing data` on every
 * value its own check accepts. The `try` around it turned that into the same `Invalid_date_range_format` toast, so the filter looked
 * strict and was in fact dead -- `01/15/2026 - 01/31/2026`, a range the vendor panel filters by, was refused on the admin panel.
 *
 * An export and a list differ on purpose in what they do with a range they cannot read. A list redirects and says so, because the
 * operator is standing in front of it. An export has nowhere to say it -- `exportRestockList(): BinaryFileResponse` -- so it exports
 * unfiltered, which is what `CustomerController::exportList` already does, and what `stringOr` in the same controller says of every
 * other filter on these screens: a filter nobody can spell is not a filter.
 */
class ADateRangeFilterIsReadTheSameWayByEveryScreenThatOffersOneTest extends TestCase
{
    use BuildsBlogSchema;
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    private const NOT_A_RANGE = '1';

    private const ONE_DAY_NOT_TWO = '01/15/2026';

    private const A_RANGE_THE_CHECK_ACCEPTS = '01/15/2026 - 01/31/2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->seedCatalog();
        $this->buildBlogSchema();
    }

    protected function tearDown(): void
    {
        $this->dropBlogSchema();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function toasts(): array
    {
        return array_map(
            static fn (array $message): array => ['type' => $message['type'], 'message' => $message['message']],
            session('laravel-toaster-magic::messages', []),
        );
    }

    private function admin(): AdminProductController
    {
        return app(AdminProductController::class);
    }

    private function vendor(): VendorProductController
    {
        return app(VendorProductController::class);
    }

    private function blog(): BlogController
    {
        return app(BlogController::class);
    }

    public function test_the_admin_restock_list_shows_a_range_its_own_check_accepts(): void
    {
        $response = $this->admin()->getRequestRestockListView(
            Request::create('/admin/products/request-restock-list', 'GET', ['restock_date' => self::A_RANGE_THE_CHECK_ACCEPTS]),
        );

        $this->assertSame([], $this->toasts(), 'a range in the very format the check asks for is not an invalid range');
        $this->assertFalse(method_exists($response, 'isRedirect') && $response->isRedirect(), 'the list renders rather than bouncing back');
    }

    public function test_the_vendor_restock_list_shows_a_range_its_own_check_accepts(): void
    {
        $response = $this->vendor()->getRequestRestockListView(
            Request::create('/vendor/products/request-restock-list', 'GET', ['restock_date' => self::A_RANGE_THE_CHECK_ACCEPTS]),
        );

        $this->assertSame([], $this->toasts());
        $this->assertFalse(method_exists($response, 'isRedirect') && $response->isRedirect());
    }

    public function test_the_admin_restock_list_still_refuses_a_range_that_is_not_one(): void
    {
        $response = $this->admin()->getRequestRestockListView(
            Request::create('/admin/products/request-restock-list', 'GET', ['restock_date' => self::NOT_A_RANGE]),
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => translate('Invalid_date_range_format')]], $this->toasts());
    }

    public function test_the_vendor_restock_list_still_refuses_a_range_that_is_not_one(): void
    {
        $response = $this->vendor()->getRequestRestockListView(
            Request::create('/vendor/products/request-restock-list', 'GET', ['restock_date' => self::NOT_A_RANGE]),
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => translate('Invalid_date_range_format')]], $this->toasts());
    }

    public function test_the_admin_restock_export_answers_a_sheet_for_a_range_that_is_not_one(): void
    {
        Excel::fake();

        $this->admin()->exportRestockList(
            Request::create('/admin/products/export-restock', 'GET', ['restock_date' => self::NOT_A_RANGE]),
        );

        Excel::assertDownloaded('restock-product-list.xlsx');
    }

    public function test_the_vendor_restock_export_answers_a_sheet_for_a_range_that_is_not_one(): void
    {
        Excel::fake();

        $this->vendor()->exportRestockList(
            Request::create('/vendor/products/export-restock', 'GET', ['restock_date' => self::NOT_A_RANGE]),
        );

        Excel::assertDownloaded('restock-product-list.xlsx');
    }

    public function test_the_blog_list_answers_for_a_publish_date_that_is_not_a_range(): void
    {
        $view = $this->blog()->getListView(
            Request::create('/admin/blog/view', 'GET', ['publish_date' => self::NOT_A_RANGE]),
        );

        $this->assertSame('blog::admin-views.blog.index', $view->name());
    }

    public function test_the_admin_restock_export_answers_a_sheet_for_one_day_rather_than_two(): void
    {
        Excel::fake();

        $this->admin()->exportRestockList(
            Request::create('/admin/products/export-restock', 'GET', ['restock_date' => self::ONE_DAY_NOT_TWO]),
        );

        Excel::assertDownloaded('restock-product-list.xlsx');
    }

    public function test_the_vendor_restock_export_answers_a_sheet_for_one_day_rather_than_two(): void
    {
        Excel::fake();

        $this->vendor()->exportRestockList(
            Request::create('/vendor/products/export-restock', 'GET', ['restock_date' => self::ONE_DAY_NOT_TWO]),
        );

        Excel::assertDownloaded('restock-product-list.xlsx');
    }

    public function test_the_blog_list_answers_for_one_day_rather_than_two(): void
    {
        $view = $this->blog()->getListView(
            Request::create('/admin/blog/view', 'GET', ['publish_date' => self::ONE_DAY_NOT_TWO]),
        );

        $this->assertSame('blog::admin-views.blog.index', $view->name());
    }

    public function test_the_blog_list_filters_by_a_range_it_can_read(): void
    {
        $view = $this->blog()->getListView(
            Request::create('/admin/blog/view', 'GET', ['publish_date' => self::A_RANGE_THE_CHECK_ACCEPTS]),
        );

        $this->assertSame('blog::admin-views.blog.index', $view->name());
    }

    public function test_the_two_days_of_the_filter_window_narrow_the_restock_list(): void
    {
        $product = Product::withoutGlobalScopes()->value('id');
        Product::withoutGlobalScopes()->where('id', $product)->update(['added_by' => 'admin']);
        foreach (['2026-01-10 09:00:00', '2026-01-20 23:30:00', '2026-02-05 09:00:00'] as $askedAt) {
            DB::table('restock_products')->insert(['product_id' => $product, 'created_at' => $askedAt, 'updated_at' => $askedAt]);
        }
        $days = fn (array $asked): array => $this->admin()->getRequestRestockListView(Request::create('/admin/products/request-restock-list', 'GET', $asked))
            ->getData()['restockProducts']->map(fn (RestockProduct $row): string => $row->created_at->toDateString())->sort()->values()->all();

        $this->assertSame(['2026-01-10', '2026-01-20', '2026-02-05'], $days([]));
        $this->assertSame(['2026-01-20'], $days(['from' => '2026-01-15', 'to' => '2026-01-20']), 'the last day is held whole');
        $this->assertSame(['2026-01-20', '2026-02-05'], $days(['from' => '2026-01-15']), 'a window may be left open at its end');
        $this->assertSame(['2026-01-10'], $days(['to' => '2026-01-15']), 'and at its beginning');
    }

    public function test_days_that_are_not_days_are_refused_in_the_window_too(): void
    {
        $response = $this->vendor()->getRequestRestockListView(Request::create('/vendor/products/request-restock-list', 'GET', ['from' => 'x', 'to' => '2026-01-20']));

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => translate('Invalid_date_range_format')]], $this->toasts());
    }
}
