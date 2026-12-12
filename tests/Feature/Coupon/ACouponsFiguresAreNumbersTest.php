<?php

namespace Tests\Feature\Coupon;

use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Http\Requests\Admin\CouponAddRequest;
use App\Http\Requests\Admin\CouponUpdateRequest;
use App\Models\Seller;
use App\Services\CouponService;
use App\Utils\Convert;
use Exception;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;
use Throwable;
use TypeError;

/**
 * A coupon's four typed figures are numbers, and none of them is below zero, on all six screens that write one.
 *
 * `coupons.min_purchase`, `coupons.discount` and `coupons.max_discount` are `DECIMAL(40,20) NOT NULL`; `coupons.limit` is a nullable
 * integer counting how many times ONE customer may use the coupon. Six screens set them from a posted figure and not one of them asked
 * what the figure was:
 *
 *   admin panel add       App\Http\Requests\Admin\CouponAddRequest       -> CouponService::getAddData()    -> currencyConverter()
 *   admin panel update    App\Http\Requests\Admin\CouponUpdateRequest    -> CouponService::getUpdateData() -> currencyConverter()
 *   vendor panel add      App\Http\Requests\Vendor\CouponRequest         -> CouponService::getCouponData() -> currencyConverter()
 *   vendor panel update   App\Http\Requests\Vendor\CouponUpdateRequest   -> CouponService::getCouponData() -> currencyConverter()
 *   seller app store      RestAPI/v3/seller/CouponController::store()    -> Convert::usd()
 *   seller app update     RestAPI/v3/seller/CouponController::update()   -> Convert::usd()
 *
 * TWO DIFFERENT THINGS HAPPENED, because the two halves convert with different helpers:
 *
 *  - A WORD. `currencyConverter(float|null $amount = 0, string $to = USD)` is typed, and PHP 8 answers a non-numeric string with a
 *    TypeError. A TypeError is an `Error` and not an `Exception`, so the admin screen's own `catch (Exception $e)` never saw it and the
 *    operator got a 500; the vendor screen has no catch at all. `Convert::usd()` is untyped and is `floatval()`, so on the seller app the
 *    same word was stored, silently, as 0 -- a coupon with no minimum purchase, or none of the discount the seller meant to give.
 *  - A FIGURE BELOW ZERO. Stored as typed on all six, and the coupon it makes is listed as live and refused at every cart. Which sentence
 *    the customer gets depends on which figure went negative, and both are pinned in CouponMinimumPurchaseBoundaryTest: a discount of zero
 *    or less falls past `if ($discount > 0)` in `OrderManager::getTotalCouponAmount()` to `coupon_not_valid`, and a negative `limit` is
 *    never greater than a use count that starts at zero, so `sorry_this_coupon_is_not_valid_for_this_user`.
 *
 * `Coupon::MONEY_FIGURE_RULES` and `Coupon::USES_PER_CUSTOMER_RULES` are declared once on the model and applied at all six, and each
 * writer keeps its OWN rule about whether the field has to be there -- `required` for the minimum purchase, `required_if` for the discount
 * and the limit -- because that is each screen's business and not this one's.
 *
 * NOT TOUCHED, deliberately. `min_purchase > eligible total`, the eligibility rule the coupon notes name. `CouponService::checkConditions()`,
 * the ADMIN rule that a flat discount may not exceed the minimum purchase, which is a different question from eligibility and is pinned
 * where it lives (AdminCouponMinimumMessageTest). The percentage reading in `CouponDiscount`. No figure's upper bound: a percentage above
 * 100 is refused by `checkConditions()` on the vendor panel and capped by `max_discount` everywhere, and raising it here would be deciding
 * something nobody asked.
 *
 * The new rules answer from `resources/lang/<locale>/validation.php`, which only `en` holds -- exactly like the 1,355 `required` rules
 * already on these forms. That gap was measured and recorded in commit 67b92c5c as the native reader's wording and not a branch's to
 * invent, so no key is added here.
 *
 * HOW EACH WRITER IS MEASURED, because it is not the same for all six and the difference matters when reading a failure. The vendor panel's
 * two screens and the seller app's two are driven through their REAL ROUTES. The admin panel's two sit behind the admin guard, the
 * marketing module switch, `money.market:coupon` and `ScopeCouponsToStaffCountries`, none of which this harness builds, so they are
 * measured through their real FormRequest's own `rules()` and `messages()` -- which is what the framework does with them -- and the
 * consequence of letting a word through is measured on the real converter below.
 */
class ACouponsFiguresAreNumbersTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    /** The code of the coupon an `add` screen writes, which must not exist when a figure is refused. */
    private const NEW_CODE = 'NEWOFFER';

    /** The two screens driven through their own route, and the two measured through their own rule set; see the class note. */
    private const ROUTED_WRITERS = ['vendor panel add', 'vendor panel update', 'seller app store', 'seller app update'];

    private const RULE_SET_WRITERS = ['admin panel add', 'admin panel update'];

    /** The figures the fixture gave vendor 5's own coupon, which an `update` screen must leave alone when it refuses. */
    private const FIGURES_ON_RECORD = ['min_purchase' => 50.0, 'discount' => 10.0, 'max_discount' => 10.0, 'limit' => 100];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        $this->withoutTheShellMiddleware();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * Every screen that writes a coupon's figures, paired with one figure and the coupon type that figure is read under.
     *
     * The discount appears twice on purpose. Under `amount` it goes through the currency helper, which is where the 500 was; under
     * `percentage` it is a share and reaches the DECIMAL column unconverted, which a strict engine answers with 1366. One rule covers both
     * and both are read here.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function everyWriterAndFigure(): array
    {
        $cases = [];
        foreach (self::everyWriterOfACouponsFigures() as $writer) {
            foreach ([
                ['min_purchase', 'amount'],
                ['discount', 'amount'],
                ['discount', 'percentage'],
                ['max_discount', 'percentage'],
                ['limit', 'amount'],
            ] as [$figure, $couponType]) {
                $cases[$writer . ', ' . $figure . ' of a ' . $couponType . ' coupon'] = [$writer, $figure, $couponType];
            }
        }

        return $cases;
    }

    /** @return array<string, array{string}> */
    public static function everyWriterReachedThroughItsOwnRoute(): array
    {
        return array_combine(
            keys: self::ROUTED_WRITERS,
            values: array_map(static fn (string $writer): array => [$writer], self::ROUTED_WRITERS),
        );
    }

    /** @return list<string> */
    private static function everyWriterOfACouponsFigures(): array
    {
        return [...self::RULE_SET_WRITERS, ...self::ROUTED_WRITERS];
    }

    #[DataProvider('everyWriterAndFigure')]
    public function test_a_figure_below_zero_is_refused(string $writer, string $figure, string $couponType): void
    {
        $this->assertSame(
            [$figure],
            $this->refusedFiguresFrom(writer: $writer, coupon: [$figure => -5, 'discount_type' => $couponType]),
            $writer . ' took ' . $figure . ' = -5 on a ' . $couponType . ' coupon, and a coupon carrying it is listed as live and '
            . 'refused at every cart',
        );
    }

    #[DataProvider('everyWriterAndFigure')]
    public function test_a_figure_that_is_not_a_number_is_refused(string $writer, string $figure, string $couponType): void
    {
        $this->assertSame(
            [$figure],
            $this->refusedFiguresFrom(writer: $writer, coupon: [$figure => 'twenty', 'discount_type' => $couponType]),
            $writer . ' took the word twenty as ' . $figure . ' on a ' . $couponType . ' coupon: a 500 where the figure is converted, '
            . 'or a silent zero where it is not',
        );
    }

    #[DataProvider('everyWriterAndFigure')]
    public function test_the_figures_an_operator_really_types_are_still_taken(string $writer, string $figure, string $couponType): void
    {
        $this->assertSame(
            [],
            $this->refusedFiguresFrom(writer: $writer, coupon: [$figure => $figure === 'limit' ? 3 : 7.5, 'discount_type' => $couponType]),
            $writer . ' refused a ' . $figure . ' an operator may legitimately type, which is a new refusal and not a fix',
        );
    }

    #[DataProvider('everyWriterAndFigure')]
    public function test_a_figure_of_zero_is_still_taken(string $writer, string $figure, string $couponType): void
    {
        $this->assertSame(
            [],
            $this->refusedFiguresFrom(writer: $writer, coupon: [$figure => 0, 'discount_type' => $couponType]),
            'zero is a figure each of these four may legitimately hold -- a coupon with no minimum, no cap, no discount or no per-customer '
            . 'limit -- and ' . $writer . ' refused it for ' . $figure,
        );
    }

    #[DataProvider('everyWriterReachedThroughItsOwnRoute')]
    public function test_a_refused_coupon_is_not_written_and_a_coupon_on_record_is_not_changed(string $writer): void
    {
        $this->refusedFiguresFrom(writer: $writer, coupon: ['discount' => -5, 'discount_type' => 'amount']);

        $this->assertSame(
            0,
            DB::table('coupons')->where('code', self::NEW_CODE)->count(),
            $writer . ' wrote the coupon it had just refused',
        );
        $this->assertSame(
            self::FIGURES_ON_RECORD,
            $this->theFiguresOf('MINE'),
            $writer . ' changed the figures of the coupon on record while refusing the edit',
        );
    }

    /**
     * Why a word mattered on the four panel screens, and why their own `catch` did not help.
     *
     * This is the real helper the real service calls on the real posted figure. The assertion is about the KIND of the failure as much as
     * the failure: `catch (Exception)` -- which both admin actions wrap this call in -- does not catch an `Error`, so the operator met a
     * 500 rather than the message the screen was written to give them.
     */
    public function test_a_word_in_a_money_figure_is_a_type_error_that_the_panels_own_catch_does_not_see(): void
    {
        $thrown = null;

        try {
            (new CouponService())->getAddData(
                request: Request::create('/admin/coupon/add', 'POST', $this->aCoupon(['min_purchase' => 'twenty'])),
            );
        } catch (Throwable $caught) {
            $thrown = $caught;
        }

        $this->assertInstanceOf(
            TypeError::class,
            $thrown,
            'currencyConverter() is typed float|null, so a word is a TypeError -- if this stops being true the 500 has moved, not gone',
        );
        $this->assertNotInstanceOf(
            Exception::class,
            $thrown,
            'and it is not an Exception, which is the whole reason catch (Exception $e) in Admin\\Promotion\\CouponController did not turn '
            . 'it into a message',
        );
    }

    /** And why the same word mattered differently on the seller app's two screens: no error, a figure of nothing, written and saved. */
    public function test_a_word_in_a_money_figure_is_silently_nothing_in_the_helper_the_seller_app_converts_with(): void
    {
        $this->assertSame(
            0.0,
            (float) Convert::usd('twenty'),
            'Convert::usd() is floatval(), so the seller app stored a word as 0 and the seller was told the coupon was added',
        );
    }

    /**
     * The figures the given writer refused, as a sorted list of field names; empty when it took the coupon.
     *
     * @param array<string, mixed> $coupon
     * @return list<string>
     */
    private function refusedFiguresFrom(string $writer, array $coupon): array
    {
        $refused = match ($writer) {
            'admin panel add' => $this->whatARuleSetRefuses(
                request: CouponAddRequest::create('/admin/coupon/add', 'POST', $this->aCoupon($coupon)),
                routeUri: 'admin/coupon/add',
            ),
            'admin panel update' => $this->whatARuleSetRefuses(
                request: CouponUpdateRequest::create(
                    '/admin/coupon/update/' . $this->theCouponOnRecord(),
                    'POST',
                    $this->aCoupon($coupon + ['code' => 'MINE']),
                ),
                routeUri: 'admin/coupon/update/{id}',
            ),
            'vendor panel add' => $this->whatTheVendorPanelRefuses(
                uri: route('vendor.coupon.add'),
                coupon: $this->aCoupon($coupon),
            ),
            'vendor panel update' => $this->whatTheVendorPanelRefuses(
                uri: route('vendor.coupon.update', ['id' => $this->theCouponOnRecord()]),
                coupon: $this->aCoupon($coupon + ['code' => 'MINE']),
            ),
            'seller app store' => $this->whatTheSellerAppRefuses(
                method: 'postJson',
                uri: '/api/v3/seller/coupon/store',
                coupon: $this->aCoupon($coupon),
            ),
            'seller app update' => $this->whatTheSellerAppRefuses(
                method: 'putJson',
                uri: '/api/v3/seller/coupon/update/' . $this->theCouponOnRecord(),
                coupon: $this->aCoupon($coupon + ['code' => 'MINE']),
            ),
        };

        $figures = ['min_purchase', 'discount', 'max_discount', 'limit'];

        $this->assertSame(
            [],
            array_values(array_diff($refused, $figures)),
            $writer . ' refused a field that is not one of the four figures, so the posted coupon is wrong and not the rule under test: '
            . implode(', ', $refused),
        );

        $refusedFigures = array_values(array_intersect($refused, $figures));
        sort($refusedFigures);

        return $refusedFigures;
    }

    /**
     * What a FormRequest's own rules refuse, run the way the framework runs them.
     *
     * The request is bound to a real route, because these rule sets read the request as an array and `Request::offsetExists()` asks the
     * route for its parameters; `CouponUpdateRequest` then takes the coupon's id from it for `Rule::unique()->ignore()`.
     *
     * @return list<string>
     */
    private function whatARuleSetRefuses(FormRequest $request, string $routeUri): array
    {
        $route = (new Route(methods: 'POST', uri: $routeUri, action: ['uses' => static fn (): null => null]))->bind($request);
        $request->setRouteResolver(static fn (): Route => $route);

        return Validator::make($request->all(), $request->rules(), $request->messages())->errors()->keys();
    }

    /**
     * What a vendor panel screen refuses, through its own route: a FormRequest failure redirects back and the fields are in the session.
     *
     * @param array<string, mixed> $coupon
     * @return list<string>
     */
    private function whatTheVendorPanelRefuses(string $uri, array $coupon): array
    {
        $this->actAsTheVendorInThePanel();
        $this->post(uri: $uri, data: $coupon);

        $errors = session('errors');

        return $errors ? $errors->getBag('default')->keys() : [];
    }

    /**
     * What a seller app screen refuses, through its own route. The two answer differently and both are read as they answer: `store` builds
     * its own 403 out of `Helpers::validationErrorProcessor()`, `update` lets `validate()` throw and the JSON handler answers 422.
     *
     * @param array<string, mixed> $coupon
     * @return list<string>
     */
    private function whatTheSellerAppRefuses(string $method, string $uri, array $coupon): array
    {
        $response = $this->withHeader('Authorization', 'Bearer ' . self::VENDOR_TOKEN)->{$method}($uri, $coupon);

        if ($response->getStatusCode() === 403) {
            return array_values(array_column((array) $response->json('message'), 'code'));
        }

        return array_keys((array) $response->json('errors'));
    }

    /** @return array<string, mixed> */
    private function aCoupon(array $overrides = []): array
    {
        return $overrides + [
            'coupon_type' => 'discount_on_purchase',
            'coupon_bearer' => 'seller',
            'seller_id' => self::VENDOR,
            'customer_id' => 0,
            'limit' => 5,
            'discount_type' => 'amount',
            'discount' => 10,
            'min_purchase' => 100,
            'max_discount' => 10,
            'code' => self::NEW_CODE,
            'title' => 'Winter offer',
            'start_date' => now()->toDateString(),
            'expire_date' => now()->addDays(30)->toDateString(),
        ];
    }

    private function theCouponOnRecord(): int
    {
        return (int) DB::table('coupons')->where('code', 'MINE')->value('id');
    }

    /** @return array<string, float|int> */
    private function theFiguresOf(string $code): array
    {
        $coupon = DB::table('coupons')->where('code', $code)->first();

        return [
            'min_purchase' => (float) $coupon->min_purchase,
            'discount' => (float) $coupon->discount,
            'max_discount' => (float) $coupon->max_discount,
            'limit' => (int) $coupon->limit,
        ];
    }

    private function actAsTheVendorInThePanel(): void
    {
        $this->withoutMiddleware([SellerMiddleware::class, SellerStaffAccessMiddleware::class]);
        $this->actingAs((new Seller())->forceFill(['id' => self::VENDOR, 'f_name' => 'Vendor']), 'seller');
    }
}
