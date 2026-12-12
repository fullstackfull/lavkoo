<?php

namespace Tests\Feature\Wallet;

use App\Models\Seller;
use App\Services\WithdrawRequestService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The amount a seller asks to withdraw is a number above zero before any of the five write paths moves money.
 *
 * `docs/gcc/tools/which_posted_figures_no_rule_set_names.php` reports seven lines for this family -- five methods and the two transaction
 * closures the census counts a second time -- because the comparison each site makes is `$request['amount'] > 0` and `'banana' > 0` is
 * TRUE in PHP 8, as is `'5abc' > 0`. Measured, not recalled:
 *
 * | figure    | `> 0` | `is_numeric` |
 * |-----------|-------|--------------|
 * | `banana`  | true  | false        |
 * | `5abc`    | true  | false        |
 * | `-5`      | false | true         |
 * | `0`       | false | true         |
 * | `''`      | false | false        |
 *
 * So the comparison alone would let two of those five through. What actually refuses them is one line of one service:
 * `WithdrawRequestService::getWithdrawAmountInWalletCurrency(mixed)` opens `if (!is_numeric($requestedAmount) || ...) return null;`, and
 * every one of the five sites refuses on `is_null($amountInWalletCurrency)` BEFORE the comparison runs. That is the bound the register
 * records for all seven lines, and until this class existed nothing proved it: the register's reason was a reading, not a measurement.
 *
 * The two vendor-panel sites carry a second bound the census cannot see at all. `App\Http\Requests\Vendor\WithdrawRequest` names
 * `amount` as `required|numeric`, so a word never reaches the controller there -- but the census reads the transaction CLOSURE as its own
 * unit, and a closure's signature names no FormRequest, so the rule set is invisible from where the figure is used.
 *
 * Every test drives the real route through the real seller authentication, and every refusal asserts that neither the wallet nor the
 * request row moved. A refusal that answered 403 while still debiting a wallet would pass a status assertion and fail these.
 */
class AWithdrawalAmountIsANumberBeforeItMovesMoneyTest extends TestCase
{
    use BuildsSellerWithdrawSchema;
    use RestoresLanguageFiles;

    private const SELLER_ID = 1;

    private const TOKEN = 'seller-token-9876543210-9876543210-9876543210';

    private const OFFERED = 1;

    private const PENDING = 0;

    private const EXISTING_REQUEST = 1;

    /** The wallet as setUp leaves it: one pending request of 200 already filed against an earning of 1000. */
    private const EARNING = 800.0;

    private const PENDING_WITHDRAW = 200.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildSellerWithdrawSchema();
        $this->useSingleCurrency();

        $this->insertSeller(self::SELLER_ID, self::TOKEN);
        $this->insertWallet(self::SELLER_ID, totalEarning: self::EARNING, pendingWithdraw: self::PENDING_WITHDRAW);
        $this->insertWithdrawalMethod(self::OFFERED, 'Bank');
        $this->insertRequest(self::EXISTING_REQUEST, self::SELLER_ID, amount: 200, approved: self::PENDING, methodId: self::OFFERED);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * Each of these is refused by one of the two halves of the guard, and the table above says which: a word by the service's
     * `is_numeric`, a figure at or below zero by the site's own comparison. The point of driving all five through every site is that
     * neither half may be dropped without a route starting to accept one of these.
     *
     * @return array<string, array{mixed}>
     */
    public static function theFiguresThatAreNotAnAmount(): array
    {
        return [
            'a word' => ['banana'],
            'a figure with a word stuck to it' => ['5abc'],
            'nothing at all' => [''],
            'below zero as a string' => ['-5'],
            'below zero as a number' => [-5],
            'zero' => [0],
        ];
    }

    #[DataProvider('theFiguresThatAreNotAnAmount')]
    public function test_the_seller_app_refuses_to_file_a_request_for_a_figure_that_is_not_an_amount(mixed $amount): void
    {
        $response = $this->appFiles($amount);

        $response->assertStatus(403);
        $this->assertNothingMoved();
    }

    #[DataProvider('theFiguresThatAreNotAnAmount')]
    public function test_the_seller_app_refuses_to_change_a_request_to_a_figure_that_is_not_an_amount(mixed $amount): void
    {
        $response = $this->appChanges(self::EXISTING_REQUEST, $amount);

        $response->assertStatus(403);
        $this->assertNothingMoved();
    }

    #[DataProvider('theFiguresThatAreNotAnAmount')]
    public function test_the_legacy_app_refuses_to_file_a_request_for_a_figure_that_is_not_an_amount(mixed $amount): void
    {
        $response = $this->legacyAppFiles($amount);

        $response->assertStatus(400);
        $this->assertNothingMoved();
    }

    #[DataProvider('theFiguresThatAreNotAnAmount')]
    public function test_the_vendor_panel_refuses_to_file_a_request_for_a_figure_that_is_not_an_amount(mixed $amount): void
    {
        $this->panelFiles($amount);

        $this->assertTheVendorWasToldNo();
        $this->assertNothingMoved();
    }

    #[DataProvider('theFiguresThatAreNotAnAmount')]
    public function test_the_vendor_panel_refuses_to_change_a_request_to_a_figure_that_is_not_an_amount(mixed $amount): void
    {
        $this->panelChanges(self::EXISTING_REQUEST, $amount);

        $this->assertTheVendorWasToldNo();
        $this->assertNothingMoved();
    }

    public function test_each_of_the_five_paths_still_files_the_amount_a_seller_really_asks_for(): void
    {
        $this->appFiles(100)->assertStatus(200);
        $this->assertSame(['total_earning' => 700.0, 'pending_withdraw' => 300.0], $this->wallet(self::SELLER_ID));

        $this->appChanges(self::EXISTING_REQUEST, 150)->assertStatus(200);
        $this->assertSame(150.0, $this->amountOfRequest(self::EXISTING_REQUEST));

        $this->legacyAppFiles(50)->assertStatus(200);
        $this->panelFiles(25);
        $this->panelChanges(self::EXISTING_REQUEST, 175);

        $this->assertNotContains('error', $this->toastTypes());
        $this->assertSame(175.0, $this->amountOfRequest(self::EXISTING_REQUEST));
    }

    /**
     * The service is the bound, read directly. `-5` is a number, so it comes back converted: the service's job is to answer whether the
     * figure can be converted at a rate the store holds, and whether it is ABOVE zero is each site's own comparison.
     */
    public function test_the_service_answers_null_for_anything_that_is_not_a_number(): void
    {
        $service = app(WithdrawRequestService::class);

        $this->assertNull($service->getWithdrawAmountInWalletCurrency(requestedAmount: 'banana'));
        $this->assertNull($service->getWithdrawAmountInWalletCurrency(requestedAmount: '5abc'));
        $this->assertNull($service->getWithdrawAmountInWalletCurrency(requestedAmount: ''));
        $this->assertNull($service->getWithdrawAmountInWalletCurrency(requestedAmount: null));
        $this->assertSame(200.0, (float) $service->getWithdrawAmountInWalletCurrency(requestedAmount: '200'));
        $this->assertSame(-5.0, (float) $service->getWithdrawAmountInWalletCurrency(requestedAmount: '-5'));
    }

    /**
     * Why the service has to be the bound: two of the six figures above are GREATER than zero as far as PHP is concerned, so a site
     * that compared and nothing else would file a withdrawal for a word. This is the measurement the register's reason rests on.
     */
    public function test_the_comparison_each_site_makes_would_let_a_word_through_on_its_own(): void
    {
        $this->assertTrue('banana' > 0, "PHP 8 compares a non-numeric string to 0 as a string, and 'banana' wins");
        $this->assertTrue('5abc' > 0);
        $this->assertFalse(is_numeric('banana'));
        $this->assertFalse(is_numeric('5abc'));
    }

    /**
     * @return array<string, array{string, string}> the file and the method whose body must refuse before it compares
     */
    public static function theFiveSitesThatMoveAWithdrawal(): array
    {
        return [
            'the legacy app' => ['app/Http/Controllers/RestAPI/v2/seller/SellerController.php', 'withdraw_request'],
            'the seller app, filing' => ['app/Http/Controllers/RestAPI/v3/seller/SellerController.php', 'withdraw_request'],
            'the seller app, changing' => ['app/Http/Controllers/RestAPI/v3/seller/SellerController.php', 'withdraw_request_update'],
            'the vendor panel, filing' => ['app/Http/Controllers/Vendor/DashboardController.php', 'getWithdrawRequest'],
            'the vendor panel, changing' => ['app/Http/Controllers/Vendor/DashboardController.php', 'updateWithdrawRequest'],
        ];
    }

    /**
     * The register answers all seven census lines with one sentence about this service, so the shape that sentence describes is asserted
     * rather than left to a reader: the figure goes through the service, and the null it can answer is refused in the same method, before
     * the comparison the census saw.
     */
    #[DataProvider('theFiveSitesThatMoveAWithdrawal')]
    public function test_every_site_asks_the_service_and_refuses_its_null_before_it_compares(string $file, string $method): void
    {
        $body = $this->bodyOf($file, $method);

        $asked = strpos($body, 'getWithdrawAmountInWalletCurrency');
        $refused = strpos($body, 'is_null($amountInWalletCurrency)');
        $compared = strpos($body, "\$request['amount'] > 0");

        $this->assertNotFalse($asked, "{$file}::{$method}() no longer asks the service for the amount in wallet currency");
        $this->assertNotFalse($refused, "{$file}::{$method}() no longer refuses the null the service answers for a figure that is not a number");
        $this->assertNotFalse($compared, "{$file}::{$method}() no longer compares the asked amount with zero");
        $this->assertLessThan($refused, $asked, "{$file}::{$method}() refuses before it asks, which cannot be the order");
        $this->assertLessThan($compared, $refused, "{$file}::{$method}() compares before it refuses the service's null, so a word reaches the comparison");
    }

    /**
     * The second bound on the two panel sites, which the census cannot see because it reads the transaction closure as its own unit and a
     * closure names no FormRequest. A word never reaches the panel controller at all.
     */
    public function test_the_vendor_panel_also_has_a_rule_set_that_names_the_amount(): void
    {
        $rules = (new \App\Http\Requests\Vendor\WithdrawRequest())->rules();

        $this->assertArrayHasKey('amount', $rules);
        $this->assertStringContainsString('numeric', (string) $rules['amount']);
    }

    private function appFiles(mixed $amount): TestResponse
    {
        return $this->withToken(self::TOKEN)->postJson('/api/v3/seller/balance-withdraw', [
            'withdraw_method_id' => self::OFFERED, 'amount' => $amount, 'account' => 'SA00',
        ]);
    }

    private function appChanges(int $requestId, mixed $amount): TestResponse
    {
        return $this->withToken(self::TOKEN)->postJson('/api/v3/seller/balance-withdraw-update', [
            'withdraw_request_id' => $requestId, 'withdraw_method_id' => self::OFFERED, 'amount' => $amount, 'account' => 'SA00',
        ]);
    }

    private function legacyAppFiles(mixed $amount): TestResponse
    {
        return $this->withToken(self::TOKEN)->postJson('/api/v2/seller/balance-withdraw', ['amount' => $amount]);
    }

    private function panelFiles(mixed $amount): TestResponse
    {
        $this->actingAs(Seller::query()->findOrFail(self::SELLER_ID), 'seller');

        return $this->from('/vendor/dashboard')->post(route('vendor.dashboard.withdraw-request'), [
            'withdraw_method' => self::OFFERED, 'amount' => $amount, 'method_info' => ['account' => 'SA00'],
        ]);
    }

    private function panelChanges(int $requestId, mixed $amount): TestResponse
    {
        $this->actingAs(Seller::query()->findOrFail(self::SELLER_ID), 'seller');

        return $this->from('/vendor/dashboard')->post(route('vendor.dashboard.withdraw-request-update'), [
            'withdraw_request_id' => $requestId, 'withdraw_method' => self::OFFERED, 'amount' => $amount, 'method_info' => ['account' => 'SA00'],
        ]);
    }

    /**
     * No money moved and no second request was filed: the wallet is as setUp left it and the one pending request still asks for what it
     * asked for. A route that answered a refusal and wrote anyway fails here rather than passing on its status code.
     */
    private function assertNothingMoved(): void
    {
        $this->assertSame(
            ['total_earning' => self::EARNING, 'pending_withdraw' => self::PENDING_WITHDRAW],
            $this->wallet(self::SELLER_ID),
            'the wallet moved on a figure that is not an amount',
        );
        $this->assertSame(1, DB::table('withdraw_requests')->count(), 'a request was filed for a figure that is not an amount');
        $this->assertSame(200.0, $this->amountOfRequest(self::EXISTING_REQUEST), 'the pending request was rewritten with a figure that is not an amount');
    }

    /** The panel refuses by whichever comes first: the form request's rule on `amount`, or the controller's own toast. */
    private function assertTheVendorWasToldNo(): void
    {
        $this->assertNotContains('success', $this->toastTypes());
        $validationErrors = session('errors');
        $this->assertTrue(
            in_array('error', $this->toastTypes(), true) || ($validationErrors !== null && $validationErrors->has('amount')),
            'the vendor panel neither refused the amount nor said anything about it',
        );
    }

    private function amountOfRequest(int $id): ?float
    {
        $row = DB::table('withdraw_requests')->where('id', $id)->first();

        return $row === null ? null : (float) $row->amount;
    }

    private function bodyOf(string $file, string $method): string
    {
        $source = (string) file_get_contents(base_path($file));
        $from = strpos($source, "function {$method}(");
        $this->assertNotFalse($from, "{$file} no longer declares {$method}()");

        $next = strpos($source, "\n    public function ", $from + 1);

        return substr($source, $from, ($next === false ? strlen($source) : $next) - $from);
    }
}
