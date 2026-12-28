<?php

namespace Tests\Feature\StaffScope;

use App\Enums\ExportFileNames\Admin\RefundRequest as RefundRequestFile;
use App\Exports\OrderExport;
use App\Exports\RefundRequestExport;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\BuildsWhatACustomerSaidAndHolds;
use Tests\Support\RendersNoViews;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * "An employee is scoped by legal entity as well as by country and a request outside the entity is refused" (GCC-14, g:255).
 *
 * One company stands in one country (`legal_entities.country` is unique), so the scope of an employee's countries IS the scope of their
 * companies; `ACountryScopeIsACompanyScopeTest` holds the two premises and says what has to be built the day a country may hold two. This
 * class proves the sentence where an employee meets it: in the real order list, order page, refund, invoice and search, over the orders of
 * two registered companies. Which company an order belongs to is written by the application's own writer, `OrderStorefrontSnapshot`, and
 * nowhere here by hand.
 *
 * Employee 20 is Kuwait's and employee 9 holds no country. Order 202 holds a Kuwaiti product and is the Kuwaiti company's, 201 a Saudi one
 * and is the Saudi company's. Each order has one refund request, numbered like it.
 */
class AnEmployeeIsScopedByTheCompanyOfTheirCountryTest extends TestCase
{
    use BuildsLegalEntityWorld;
    use BuildsStaffReportWorld;
    use BuildsWhatACustomerSaidAndHolds;
    use RendersNoViews;
    use RestoresLanguageFiles;

    private const KUWAITI_EMPLOYEE = 20;

    private const EMPLOYEE_OF_NO_COUNTRY = 9;

    private const SAUDI_ORDER = 201;

    private const KUWAITI_ORDER = 202;

    private const NOBODYS_ORDER = 424242;

    /** The word both orders are found by in the header search: the whole value of a column it reads. */
    private const KEYWORD = 'companyword';

    /** @var array<string, int> country => the id of its company */
    private array $companies = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Event::fake();
        Excel::fake();
        $this->renderNoViews();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildStaffReportTables();
        $this->addWhatTheHeaderSearchReads();
        // A refund that is paid asks the wallet's ledger first whether cancelling its order has paid the customer back.
        WalletTables::createLedger();
        $this->buildWhatACustomerSaidAndHolds();
        $this->primeTaxSystemCache();
        $this->answerNoCustomers();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->registerTheTwoCompanies();

        DB::table('sellers')->insert(['id' => 1, 'status' => 'approved']);
        DB::table('admin_wallets')->insert(['admin_id' => 1, 'inhouse_earning' => 1000]);
        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'KW');
        $this->placeOrder(id: self::SAUDI_ORDER, product: 1);
        $this->placeOrder(id: self::KUWAITI_ORDER, product: 2);

        $this->insertStaffEmployee(id: self::KUWAITI_EMPLOYEE, modules: ['orders', 'reports', 'people', 'dashboard']);
        $this->switchStaffScopesOn();
        $this->assertSame(0, Artisan::call('gcc:staff-country:assign', ['admin_id' => self::KUWAITI_EMPLOYEE, 'countries' => 'KW', '--granted-by' => 1, '--reason' => 'They work for that market']), Artisan::output());
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        $this->tearDownLegalEntityWorld();

        parent::tearDown();
    }

    /** The premise of everything below, read off the rows the application's own writer left. */
    public function test_each_order_is_stamped_with_the_company_of_its_country(): void
    {
        $this->assertNotSame($this->companies['SA'], $this->companies['KW']);
        $this->assertSame($this->companies['SA'], (int) $this->order(self::SAUDI_ORDER)->{LegalEntityRegistry::COLUMN});
        $this->assertSame($this->companies['KW'], (int) $this->order(self::KUWAITI_ORDER)->{LegalEntityRegistry::COLUMN});
    }

    // ---- one order ---------------------------------------------------------------------------------------------------------------------------

    public function test_a_kuwaiti_employee_opens_refunds_and_prints_the_order_of_the_kuwaiti_company(): void
    {
        $this->signInAsStaff(adminId: self::KUWAITI_EMPLOYEE);

        $this->assertTheOrderIsReachedByEveryRoute(order: self::KUWAITI_ORDER);
    }

    public function test_every_one_of_those_routes_answers_the_order_of_the_saudi_company_like_one_that_does_not_exist(): void
    {
        $this->signInAsStaff(adminId: self::KUWAITI_EMPLOYEE);

        foreach ($this->requestsAbout(order: self::SAUDI_ORDER) as $what => $request) {
            $answer = $request();
            $unknown = $this->requestsAbout(order: self::NOBODYS_ORDER)[$what]();

            $this->assertSame(404, $answer->getStatusCode(), $what);
            $this->assertSame($this->told($unknown), $this->told($answer), $what . ' tells the employee no more than an unknown order does');
        }

        $this->assertSame(['unpaid', 'pending'], [$this->order(self::SAUDI_ORDER)->payment_status, $this->order(self::SAUDI_ORDER)->order_status]);
        $this->assertSame('pending', DB::table('refund_requests')->where('id', self::SAUDI_ORDER)->value('status'));
        $this->assertSame(0, DB::table('refund_transactions')->count(), 'and nothing was paid back');
        $this->assertSame(1000.0, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('inhouse_earning'));
    }

    // ---- lists, counts and searches -------------------------------------------------------------------------------------------------------

    public function test_the_order_of_the_saudi_company_is_in_no_list_no_count_and_no_search_of_a_kuwaiti_employee(): void
    {
        $this->signInAsStaff(adminId: self::KUWAITI_EMPLOYEE);

        $this->assertSame([self::KUWAITI_ORDER], $this->everyOrderShown(), 'every list, export and search shows the Kuwaiti order alone');
        $this->assertSame([1, 1, 1, 1], $this->everyCount(), 'and every count is one');
    }

    // ---- who is not restricted -------------------------------------------------------------------------------------------------------------

    public function test_an_unrestricted_employee_reaches_the_orders_of_both_companies(): void
    {
        $this->signInAsStaff(adminId: self::EMPLOYEE_OF_NO_COUNTRY);

        $this->assertSame([self::SAUDI_ORDER, self::KUWAITI_ORDER], $this->everyOrderShown());
        $this->assertSame([2, 2, 2, 2], $this->everyCount());
        $this->assertTheOrderIsReachedByEveryRoute(order: self::SAUDI_ORDER);
        $this->assertTheOrderIsReachedByEveryRoute(order: self::KUWAITI_ORDER);
    }

    // ---- the requests -------------------------------------------------------------------------------------------------------------------------

    /**
     * Every route of the criterion that is about one order, by what an employee does with it, in the order they do it.
     *
     * @return array<string, callable(): TestResponse>
     */
    private function requestsAbout(int $order): array
    {
        $decide = fn (array $decision): TestResponse => $this->postJson('/admin/refund-section/refund/refund-status-update', ['id' => $order] + $decision);

        return [
            'the page of the order' => fn (): TestResponse => $this->getJson("/admin/orders/details/{$order}"),
            'its invoice' => fn (): TestResponse => $this->printed("/admin/orders/generate-invoice/{$order}"),
            'its payment status' => fn (): TestResponse => $this->postJson('/admin/orders/payment-status', ['id' => $order, 'payment_status' => 'paid']),
            'its refund request' => fn (): TestResponse => $this->getJson("/admin/refund-section/refund/details/{$order}"),
            'approving the refund' => fn (): TestResponse => $decide(['refund_status' => 'approved', 'approved_note' => 'Covered']),
            'paying the refund' => fn (): TestResponse => $decide(['refund_status' => 'refunded', 'payment_method' => 'cash', 'payment_info' => 'Handed over']),
        ];
    }

    private function assertTheOrderIsReachedByEveryRoute(int $order): void
    {
        foreach ($this->requestsAbout(order: $order) as $what => $request) {
            [$status, $body] = $this->told($request());
            $this->assertSame([200, null], [$status, $body['error'] ?? null], "{$what} of order {$order}");
        }

        $this->assertSame('paid', $this->order($order)->payment_status);
        $this->assertSame('refunded', DB::table('refund_requests')->where('id', $order)->value('status'));
        $this->assertSame(1, DB::table('refund_transactions')->where('order_id', $order)->count(), 'the refund was paid, once');
    }

    /** @return list<int> the orders of every list, export and search, which have to agree */
    private function everyOrderShown(): array
    {
        $shown = [
            'the order list' => $this->idsOf($this->get('/admin/orders/list/all')->assertOk()->viewData('orders')),
            'the order list, searched' => $this->idsOf($this->get('/admin/orders/list/all?searchValue=20')->assertOk()->viewData('orders')),
            'the export of the orders' => $this->exported(uri: '/admin/orders/export-excel/all', file: 'Orders.xlsx', export: OrderExport::class, rows: 'orders'),
            'the refund list' => $this->idsOf($this->get('/admin/refund-section/refund/list/pending')->assertOk()->viewData('refundList')),
            'the export of the refunds' => $this->exported(
                uri: '/admin/refund-section/refund/export/pending', file: RefundRequestFile::EXPORT_XLSX, export: RefundRequestExport::class, rows: 'refundList',
            ),
            'the header search' => $this->ordersFoundBy('/admin/advanced-search'),
            'the search of the new sidebar' => $this->ordersFoundBy('/admin/v2/advanced-search'),
        ];

        foreach ($shown as $what => $orders) {
            $this->assertSame($shown['the order list'], $orders, $what);
        }

        return $shown['the order list'];
    }

    /** @return list<int> what the counters say: the order list, the news of the header, the order report and the page of the customer */
    private function everyCount(): array
    {
        // Opening the order list marks its orders as seen, and the header counts the ones nobody has seen.
        DB::table('orders')->update(['checked' => 0]);

        return [
            (int) $this->getJson('/admin/dashboard/real-time-activities')->assertOk()->json('new_order_count'),
            (int) $this->get('/admin/orders/list/all')->viewData('allOrdersInfo')['pending_order'],
            (int) $this->get('/admin/report/order')->assertOk()->viewData('order_count')['total_order'],
            (int) $this->get('/admin/customer/view/1')->assertOk()->viewData('orderStatusArray')['total_order'],
        ];
    }

    /** @return list<int> every order the answer links to, whatever kind of hit it hangs on */
    private function ordersFoundBy(string $route): array
    {
        Cache::flush();
        $this->primeTaxSystemCache();
        $answer = (string) $this->getJson($route . '?keyword=' . self::KEYWORD)->assertOk()->getContent();

        preg_match_all('#orders/details/(\d+)#', str_replace('\\/', '/', $answer), $matches);
        $found = array_values(array_unique(array_map('intval', $matches[1])));
        sort($found);

        return $found;
    }

    /** @return list<int> */
    private function exported(string $uri, string $file, string $export, string $rows): array
    {
        $this->get($uri)->assertOk();
        $ids = [];
        Excel::assertDownloaded($file, function (object $downloaded) use ($export, $rows, &$ids): bool {
            $this->assertInstanceOf($export, $downloaded);
            $ids = $this->idsOf($downloaded->view()->getData()['data'][$rows]);

            return true;
        });

        return $ids;
    }

    /** @return list<int> */
    private function idsOf(mixed $rows): array
    {
        return collect($rows instanceof AbstractPaginator ? $rows->items() : $rows)->pluck('id')->map(static fn ($id): int => (int) $id)->sort()->values()->all();
    }

    /**
     * What a client is told: the status and the body, without what APP_DEBUG adds to an error answer.
     *
     * @return array{0: int, 1: mixed}
     */
    private function told(TestResponse $response): array
    {
        $body = json_decode((string) $response->getContent(), true);

        return [$response->getStatusCode(), is_array($body) ? Arr::except($body, ['exception', 'file', 'line', 'trace']) : null];
    }

    /** A document the controller writes straight to the output; its bytes are kept out of the output of the test. */
    private function printed(string $uri): TestResponse
    {
        ob_start();

        try {
            return $this->getJson($uri);
        } finally {
            ob_end_clean();
        }
    }

    private function order(int $id): object
    {
        return DB::table('orders')->where('id', $id)->first();
    }

    // ---- the world --------------------------------------------------------------------------------------------------------------------------

    private function registerTheTwoCompanies(): void
    {
        Schema::dropIfExists('legal_entities');
        (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        $this->runLegalEntityMigrations();
        $this->turnLegalEntitiesOn();

        foreach (['SA', 'KW'] as $country) {
            $this->companies[$country] = $this->registerEntity(country: $country)->id;
        }
    }

    /** An order of one product and its refund request, stamped as every path that creates an order stamps it: from the lines it was saved with. */
    private function placeOrder(int $id, int $product): void
    {
        $this->insertStaffOrder(id: $id, products: [$product], extra: ['order_group_id' => self::KEYWORD]);
        $this->insertStaffRefund(id: $id, orderId: $id, aboutProduct: $product);
        app(OrderStorefrontSnapshot::class)->record(orderId: $id);
    }

    /** The header search reads every kind of thing the panel has; these are the kinds the order screens do not. */
    private function addWhatTheHeaderSearchReads(): void
    {
        foreach (['contacts', 'blogs', 'blog_translations', 'subscriptions', 'business_pages', 'recent_searches'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('categories', static function (Blueprint $table): void {
            $table->string('slug')->nullable();
        });
        Schema::create('contacts', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('subject')->nullable();
            $table->text('message')->nullable();
            $table->timestamps();
        });
        Schema::create('subscriptions', static function (Blueprint $table): void {
            $table->id();
            $table->string('email')->nullable();
            $table->timestamps();
        });
        Schema::create('blogs', static function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->mediumText('slug')->nullable();
            $table->string('image')->nullable();
            $table->timestamps();
        });
        Schema::create('blog_translations', static function (Blueprint $table): void {
            $table->id();
            $table->string('translation_type');
            $table->unsignedBigInteger('translation_id');
            $table->string('locale');
            $table->string('key');
            $table->text('value')->nullable();
            $table->boolean('is_draft')->default(false);
            $table->timestamps();
        });
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('name')->nullable();
            $table->string('image')->nullable();
        });
        Schema::table('brands', static function (Blueprint $table): void {
            $table->string('image')->nullable();
        });
        foreach (['2025_03_08_201607_create_business_pages_table.php', '2025_05_26_205629_create_recent_searches_table.php'] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
    }
}
