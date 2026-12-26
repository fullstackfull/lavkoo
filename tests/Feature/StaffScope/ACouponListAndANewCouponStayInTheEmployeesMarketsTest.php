<?php

namespace Tests\Feature\StaffScope;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Coupon;
use App\Models\DiscountAgreement;
use App\Exports\CouponListExport;
use App\Rules\NewCouponCountryInStaffScope;
use App\Services\DiscountShares\DecidedBy;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\CouponCountry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The two halves of the coupon scope that `StaffCouponRoutes` named, in writing, as its remaining work (GCC-14c; G-11), closed and driven
 * through the real routes.
 *
 * Every coupon action that names an id has been checked since GCC-14c, so an employee restricted to Kuwait could not switch off a Saudi
 * coupon -- but the LIST handed them every Saudi coupon's code, discount and minimum purchase, the EXPORT wrote them all to a file, and the
 * add form let them type a coupon into a market they do not work with, in that market's money. The rule table called those two actions
 * `list_not_narrowed` and `new_not_checked` because there was nothing narrowing them.
 *
 * What closes them: `StaffCountryCouponScope`, a global scope on the `Coupon` model, so a list, an export, a counter or a picker is narrowed
 * whichever way its query is written; and `NewCouponCountryInStaffScope`, asked for by `CouponCountry::newCouponRules()`, which checks what
 * the add path would really store rather than what the field says.
 *
 * Coupon 10 is Kuwaiti, 20 is Saudi, 30 belongs to no market -- which makes it the DEFAULT market's, and is what every coupon written before
 * the column existed looks like. Employee 70 holds the marketing module, which is the module these routes ask for.
 */
class ACouponListAndANewCouponStayInTheEmployeesMarketsTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const KUWAITI = 10;

    private const SAUDI = 20;

    private const NO_MARKET = 30;

    private const STAFF = 70;

    /** The master admin of the seeded world, who is restricted by nothing. */
    private const MASTER = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        View::getFinder()->prependLocation(base_path('tests/Support/staff-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);

        $this->buildStaffAdminTables();
        // StaffCountryScope::enabled() asks whether the CATALOGUE carries markets: an employee's countries mean nothing on an installation
        // that has none, and the coupon scope is switched on by the same answer as every other.
        $this->buildStaffProductTables();
        $this->buildCouponTable();
        $this->runStaffScopeMigration();
        $this->switchStaffScopesOn();
        // A coupon is read in its own market's money only while storefront currencies are on, which is CouponCountry's own condition.
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function buildCouponTable(): void
    {
        Schema::dropIfExists('coupons');
        Schema::create('coupons', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('code');
            $table->string('added_by')->default('admin');
            $table->string('coupon_type')->default('discount_on_purchase');
            $table->string('coupon_bearer')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('discount_type')->nullable();
            $table->decimal('discount', 24, 3)->default(0);
            $table->decimal('max_discount', 24, 3)->default(0);
            $table->decimal('min_purchase', 24, 3)->default(0);
            $table->integer('limit')->nullable();
            $table->date('start_date')->nullable();
            $table->date('expire_date')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_01_100000_add_storefront_country_to_coupons_table.php'))->up();
        CouponCountry::flush();

        // The two tables the screen reads beside the coupons: the orders a coupon has been used on (`withCount('order')`, keyed on the
        // coupon CODE) and the customers its picker offers. Only the columns these two queries touch.
        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('coupon_code')->nullable();
            $table->timestamps();
        });

        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('f_name')->nullable();
                $table->string('l_name')->nullable();
                $table->timestamps();
            });
        }

        // KWD active, so a Kuwaiti coupon may be typed at all: `CouponCountry::newCouponRules()` refuses a storefront whose currency is off,
        // which is its own rule and not this one's, and a world without it would make every creation case fail for the wrong reason.
        Schema::dropIfExists('currencies');
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code', 8);
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        DB::table('currencies')->insert([
            ['code' => 'SAR', 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1],
            ['code' => 'KWD', 'name' => 'Kuwaiti Dinar', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1],
            ['code' => 'AED', 'name' => 'UAE Dirham', 'symbol' => 'AED', 'exchange_rate' => 1, 'status' => 1],
        ]);

        DB::table('coupons')->insert([
            ['id' => self::KUWAITI, 'title' => 'Kuwait coupon', 'code' => 'KW10', 'storefront_country' => 'KW'],
            ['id' => self::SAUDI, 'title' => 'Saudi coupon', 'code' => 'SA20', 'storefront_country' => 'SA'],
            ['id' => self::NO_MARKET, 'title' => 'Unmarked coupon', 'code' => 'ANY30', 'storefront_country' => null],
        ]);
    }

    private function staffHolding(string ...$countries): static
    {
        $this->giveCountries(adminId: self::STAFF, countries: $countries);

        return $this->signInAsStaff(adminId: self::STAFF);
    }

    /**
     * @return list<int> the ids of the coupons the stand-in page printed
     */
    private function couponsOf(TestResponse $page): array
    {
        $page->assertOk();
        preg_match_all('/\[coupon:(\d+) /', (string) $page->getContent(), $matches);

        return array_map('intval', $matches[1]);
    }

    /** What the add path would store, asked of the real form request's rules through the real validator. */
    private function createCouponFor(?string $country): TestResponse
    {
        return $this->post('/admin/coupon/add', array_filter([
            'coupon_type' => 'first_order',
            'title' => 'A new coupon',
            'code' => 'NEW' . ($country ?? 'NONE'),
            'discount_type' => 'amount',
            'discount' => '5',
            'min_purchase' => '50',
            'start_date' => '2027-01-01',
            'expire_date' => '2027-12-31',
            'storefront_country' => $country,
        ], static fn (mixed $value): bool => $value !== null));
    }

    // ---- the list and the export -------------------------------------------------------------------------------------------------

    public function test_the_coupon_list_shows_a_restricted_employee_the_coupons_of_their_market_only(): void
    {
        $response = $this->staffHolding('KW')->get('/admin/coupon/add');

        $this->assertSame([self::KUWAITI], $this->couponsOf($response), 'the Saudi coupon and the unmarked one are not this employee\'s');
    }

    public function test_an_employee_of_the_default_market_sees_the_coupons_that_name_no_market(): void
    {
        $response = $this->staffHolding('SA')->get('/admin/coupon/add');

        $this->assertSame([self::SAUDI, self::NO_MARKET], $this->couponsOf($response), 'a coupon with no market is the default market\'s');
    }

    public function test_an_employee_of_two_markets_sees_both_and_no_others(): void
    {
        $response = $this->staffHolding('KW', 'AE')->get('/admin/coupon/add');

        $this->assertSame([self::KUWAITI], $this->couponsOf($response), 'Kuwait has one coupon and the Emirates none');
    }

    public function test_the_search_cannot_bring_back_a_coupon_of_another_market(): void
    {
        $this->staffHolding('KW');

        $this->assertSame([self::KUWAITI], $this->couponsOf($this->get('/admin/coupon/add?searchValue=coupon')), 'a word in every title');
        $this->assertSame([], $this->couponsOf($this->get('/admin/coupon/add?searchValue=SA20')), 'the code of another market\'s coupon finds nothing');
        $this->assertSame([], $this->couponsOf($this->get('/admin/coupon/add?searchValue=Unmarked')), 'nor the title of the unmarked one');
    }

    /**
     * The export is the half of this that mattered most: it writes coupon codes, discounts and minimum purchases to a FILE that leaves the
     * panel. It is driven through its real route and the real `CouponListExport`, and the rows are read back off the export object.
     */
    public function test_the_export_writes_the_rows_of_the_employees_market_and_not_the_whole_table(): void
    {
        Excel::fake();

        $this->staffHolding('KW')->get('/admin/coupon/export')->assertOk();

        Excel::assertDownloaded('Coupon-list.xlsx', function (CouponListExport $export): bool {
            $coupons = $export->view()->getData()['data']['coupon'];
            $this->assertSame([self::KUWAITI], collect($coupons)->pluck('id')->map('intval')->all());

            return true;
        });
    }

    /** The answers of the shops name the coupons they were given to, and an old answer does not say its market. */
    public function test_the_answers_of_the_shops_are_those_to_the_coupons_of_the_employees_market(): void
    {
        (require database_path('migrations/2027_03_25_100000_say_who_pays_for_a_discount.php'))->up();
        DB::table('sellers')->insertOrIgnore(['id' => 5]);
        DB::table('coupons')->update(['coupon_bearer' => 'seller', 'seller_id' => 5, 'discount_type' => 'percentage', 'discount' => 10, 'expire_date' => today()->addMonth()]);
        app(DiscountAgreements::class)->decide(
            terms: DiscountTerms::ofCoupon(Coupon::withoutGlobalScopes()->find(self::SAUDI)), sellerId: 5, decision: DiscountAgreement::ACCEPTED,
            by: new DecidedBy(type: 'seller', id: 5, name: 'The owner', through: 'vendor_panel'),
        );

        $restricted = $this->staffHolding('KW')->get('/admin/coupon/agreements');
        $this->assertSame([self::KUWAITI], $this->couponsOf($restricted));
        $restricted->assertSee('[history:withheld]', false);

        $master = $this->signInAsStaff(adminId: self::MASTER)->get('/admin/coupon/agreements');
        $this->assertEqualsCanonicalizing([self::KUWAITI, self::SAUDI, self::NO_MARKET], $this->couponsOf($master));
        $master->assertSee('[history:1]', false);
    }

    public function test_the_status_filter_cannot_widen_the_list_past_the_scope(): void
    {
        $response = $this->staffHolding('KW')->get('/admin/coupon/add?status=1');

        $this->assertSame([self::KUWAITI], $this->couponsOf($response));
    }

    /**
     * Inside a narrowed request, a lookup BY ID is narrowed too -- not only the lists -- so a screen that reads one coupon the middleware did
     * not check cannot reach another market's. The request is bound here the way the middleware binds it, because that is what makes a
     * request narrowed: nothing is narrowed by signing in alone, which is the next case.
     */
    public function test_inside_a_narrowed_request_a_coupon_of_another_market_cannot_be_read_by_id_either(): void
    {
        $this->staffHolding('KW');
        app(StaffCountryScope::class)->bind(request: request(), admin: auth('admin')->user());

        $this->assertNotNull(Coupon::query()->find(self::KUWAITI));
        $this->assertNull(Coupon::query()->find(self::SAUDI), 'the id of another market\'s coupon answers like an id that is not a coupon');
        $this->assertNull(Coupon::query()->find(self::NO_MARKET));
    }

    // ---- who is NOT narrowed -----------------------------------------------------------------------------------------------------

    public function test_the_master_admin_sees_every_market_s_coupons(): void
    {
        $response = $this->signInAsStaff(adminId: self::MASTER)->get('/admin/coupon/add');

        $this->assertSame([self::KUWAITI, self::SAUDI, self::NO_MARKET], $this->couponsOf($response));
    }

    public function test_with_the_switch_off_a_restricted_employee_sees_every_coupon_exactly_as_today(): void
    {
        config(['gcc.staff.country_scopes' => false]);

        $response = $this->staffHolding('KW')->get('/admin/coupon/add');

        $this->assertSame([self::KUWAITI, self::SAUDI, self::NO_MARKET], $this->couponsOf($response), 'the shipped behaviour is unchanged');
    }

    public function test_a_request_nothing_bound_is_narrowed_by_nothing(): void
    {
        $this->assertSame(
            [self::KUWAITI, self::SAUDI, self::NO_MARKET],
            Coupon::query()->orderBy('id')->pluck('id')->map('intval')->all(),
            'a checkout, an app, the vendor panel and a queued job see every coupon: which coupons a STOREFRONT may offer is CouponCountry::narrow()\'s business',
        );
    }

    // ---- a new coupon ------------------------------------------------------------------------------------------------------------

    public function test_a_restricted_employee_cannot_type_a_coupon_for_a_market_they_do_not_work_with(): void
    {
        $this->staffHolding('KW');

        $response = $this->createCouponFor('SA');

        $response->assertSessionHasErrors(['storefront_country']);
        $this->assertSame(0, DB::table('coupons')->where('code', 'NEWSA')->count(), 'nothing was written');
    }

    public function test_the_same_employee_can_type_one_for_the_market_they_do_work_with(): void
    {
        $this->staffHolding('KW');

        $this->createCouponFor('KW')->assertSessionHasNoErrors();

        $this->assertSame('KW', DB::table('coupons')->where('code', 'NEWKW')->value('storefront_country'));
    }

    public function test_an_employee_who_does_not_hold_the_default_market_cannot_create_a_coupon_that_names_no_market(): void
    {
        $this->staffHolding('KW');

        $response = $this->createCouponFor(null);

        $response->assertSessionHasErrors(['storefront_country']);
        $this->assertSame(0, DB::table('coupons')->where('code', 'NEWNONE')->count(), 'a coupon with no market is the default market\'s, so it is not theirs to make');
    }

    public function test_an_employee_of_the_default_market_can_create_a_coupon_that_names_no_market(): void
    {
        $this->staffHolding('SA');

        $this->createCouponFor(null)->assertSessionHasNoErrors();

        $this->assertNull(DB::table('coupons')->where('code', 'NEWNONE')->value('storefront_country'), 'stored as it always was');
    }

    public function test_an_employee_of_the_default_market_naming_it_explicitly_is_stored_as_the_unmarked_default(): void
    {
        $this->staffHolding('SA');

        $this->createCouponFor('SA')->assertSessionHasNoErrors();

        $this->assertNull(
            DB::table('coupons')->where('code', 'NEWSA')->value('storefront_country'),
            'CouponCountry stores the default market as NULL, and the rule checks what would be STORED rather than what was typed',
        );
    }

    public function test_the_master_admin_may_type_a_coupon_for_any_market(): void
    {
        $this->signInAsStaff(adminId: self::MASTER);

        $this->createCouponFor('KW')->assertSessionHasNoErrors();

        $this->assertSame('KW', DB::table('coupons')->where('code', 'NEWKW')->value('storefront_country'));
    }

    public function test_with_the_switch_off_a_restricted_employee_may_type_a_coupon_for_any_market_exactly_as_today(): void
    {
        config(['gcc.staff.country_scopes' => false]);
        $this->staffHolding('AE');

        $this->createCouponFor('KW')->assertSessionHasNoErrors();

        $this->assertSame('KW', DB::table('coupons')->where('code', 'NEWKW')->value('storefront_country'), 'a market the employee does not hold');
    }

    /**
     * While coupons are UNTRACKED -- the column has not been added, or storefront currencies are off -- every coupon is the default market's,
     * so the rule is still asked and still refuses an employee who does not hold that market. This is the case the rule's `implicit` flag is
     * for: there is no field to validate and a missing choice is still a market.
     */
    #[DataProvider('untrackedCoupons')]
    public function test_while_coupons_are_untracked_only_an_employee_of_the_default_market_may_create_one(array $configuration): void
    {
        config($configuration);
        CouponCountry::flush();

        $this->staffHolding('KW');
        $this->createCouponFor(null)->assertSessionHasErrors(['storefront_country']);

        $this->assertSame([], CouponCountry::attributesOfNewCoupon(requestedCountry: null), 'untracked: the row carries no market at all');
    }

    public static function untrackedCoupons(): array
    {
        return [
            'storefront currencies off' => [['gcc.storefronts.currency.enabled' => false]],
            'storefronts off' => [['gcc.storefronts.enabled' => false, 'gcc.storefronts.currency.enabled' => false]],
        ];
    }

    public function test_the_refusal_names_a_language_key_the_request_can_translate(): void
    {
        $this->assertSame('the_storefront_of_this_coupon_is_not_one_of_your_storefronts', NewCouponCountryInStaffScope::MESSAGE);
    }
}
