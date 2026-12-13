<?php

namespace Tests\Feature\Wallet;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerApiWorld;
use Tests\TestCase;

/**
 * A shop's first payout method is usable whichever surface saved it, and a shop's labels are its own.
 *
 * Both surfaces write `vendor_withdraw_method_infos` through one builder, and both store `is_active` as the request sends it. Only the
 * VENDOR PANEL then marked the row default and active when it was the shop's only one. The seller app's form sends no `is_active` at all,
 * so a shop that saved its first payout details in the app ended with one method that was neither default nor active -- and the withdraw
 * screen lists only `is_active = 1`, so that shop was shown no way to be paid, with nothing saying why. The rule now lives in
 * `VendorPaymentInformationService::markTheOnlyMethodAsTheDefault()` and both surfaces ask it.
 *
 * The app's form request also asked the WHOLE TABLE two questions the panel asks of the shop's own rows:
 *
 *  - `Rule::unique('vendor_withdraw_method_infos', 'method_name')` refused a label another vendor had used, and said it "has already
 *    been taken" -- a fact about somebody else's account, told to a stranger;
 *  - `exists:vendor_withdraw_method_infos,id` passes any id on the platform, so another shop's id reaches the controller and is refused
 *    there by its ownership check, while an id belonging to nobody is refused in the request -- two answers for the two cases, which
 *    tells a caller whether an id exists.
 *
 * The LABEL is now asked of `user_id`, as `PaymentInfoRequest::after()` asks it in the panel. The `id` rule is left as it is on purpose
 * and the reason is recorded in the request class: scoping it moves another shop's id from the controller's 404 into a 200 with an
 * `errors` body, and the seller app is built against that 404 (`SellerApiPayoutOwnershipTest`). No write was ever possible either way.
 *
 * The panel's own setup-guide tick is NOT closed here and is not claimed: `updateSetupGuideCacheKey(panel: 'vendor')` reads
 * `auth('seller')` and the panel's session, and the seller API carries a token and no seller session, so the helper does nothing when it
 * is called from the app. Giving it a seller to work from is a change to the session-based setup guide and not this fix.
 */
class ASellersFirstPayoutMethodIsUsableOnEitherSurfaceTest extends TestCase
{
    use BuildsSellerApiWorld;

    private const OFFERED = 1;

    private const ALSO_OFFERED = 2;

    private const OTHER_SHOPS_DETAILS = 50;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerApiWorld();
        $this->createPayoutDetailTables();

        foreach ([self::OFFERED => 'Bank', self::ALSO_OFFERED => 'Wallet'] as $id => $name) {
            DB::table('withdrawal_methods')->insert([
                'id' => $id, 'method_name' => $name, 'is_active' => 1, 'vendor_status' => 1,
                'method_fields' => json_encode([['input_name' => 'iban', 'is_required' => 1]]),
            ]);
        }

        // The panel's add also ticks the vendor setup guide, which reads the shop's own record and then the panel's session. The tick is
        // recorded in the session so the helper has nothing to write -- which step is ticked is not this test's question -- but the shop's
        // record is read whatever the session says (the default argument of `session()` is evaluated first), so the table is here too.
        DB::table('shops')->insert(['id' => 12, 'seller_id' => self::SELLER, 'name' => 'Seller 1 shop']);
        session(['setup_guide_requirements_for_vendor_' . self::SELLER => ['payment_information' => true]]);

        $this->withoutMiddleware([
            SellerMiddleware::class, SellerStaffAccessMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class,
            MaintenanceModeMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerApiWorld();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function surfaces(): array
    {
        return ['the seller app' => ['app'], 'the vendor panel' => ['panel']];
    }

    #[DataProvider('surfaces')]
    public function test_the_first_payout_method_a_shop_saves_is_its_default(string $surface): void
    {
        $response = $this->saveDetails($surface, label: 'My bank', methodId: self::OFFERED);

        $this->assertSame(200, $response->status(), 'the details were refused');
        $this->assertNull($response->json('errors'), 'the details were refused');
        $this->assertSame(
            ['is_default' => 1, 'is_active' => 1],
            $this->usabilityOf(label: 'My bank'),
            'a shop was left with a payout method it cannot be paid into',
        );
    }

    #[DataProvider('surfaces')]
    public function test_a_later_method_does_not_take_the_default_from_the_first(string $surface): void
    {
        $this->saveDetails($surface, label: 'My bank', methodId: self::OFFERED);
        $this->saveDetails($surface, label: 'My wallet', methodId: self::ALSO_OFFERED);

        $this->assertSame(['is_default' => 1, 'is_active' => 1], $this->usabilityOf(label: 'My bank'));
        $this->assertSame(['is_default' => 0, 'is_active' => 0], $this->usabilityOf(label: 'My wallet'), 'a later method made itself the default');
    }

    #[DataProvider('surfaces')]
    public function test_a_shop_is_not_given_the_default_of_another_shops_only_method(string $surface): void
    {
        DB::table('vendor_withdraw_method_infos')->insert([
            'id' => self::OTHER_SHOPS_DETAILS, 'user_id' => self::OTHER_SELLER, 'withdraw_method_id' => self::OFFERED,
            'method_name' => 'Their bank', 'method_info' => json_encode(['iban' => 'SA-THEIRS']), 'is_active' => 0, 'is_default' => 0,
        ]);

        $this->saveDetails($surface, label: 'My bank', methodId: self::OFFERED);

        $this->assertSame(['is_default' => 1, 'is_active' => 1], $this->usabilityOf(label: 'My bank'));
        $this->assertSame(['is_default' => 0, 'is_active' => 0], $this->usabilityOf(label: 'Their bank'), "another shop's method was touched");
    }

    public function test_a_label_another_shop_has_used_is_still_a_shops_to_use(): void
    {
        DB::table('vendor_withdraw_method_infos')->insert([
            'id' => self::OTHER_SHOPS_DETAILS, 'user_id' => self::OTHER_SELLER, 'withdraw_method_id' => self::OFFERED,
            'method_name' => 'My bank', 'method_info' => json_encode(['iban' => 'SA-THEIRS']), 'is_active' => 1, 'is_default' => 1,
        ]);

        $response = $this->saveDetails('app', label: 'My bank', methodId: self::OFFERED);

        $this->assertNull($response->json('errors'), 'a shop was refused a label because another vendor had used it');
        $this->assertSame(1, DB::table('vendor_withdraw_method_infos')->where('user_id', self::SELLER)->count());
    }

    public function test_a_shop_still_cannot_use_one_label_twice(): void
    {
        $this->saveDetails('app', label: 'My bank', methodId: self::OFFERED);

        $response = $this->saveDetails('app', label: 'My bank', methodId: self::ALSO_OFFERED);

        // The app's form request answers a refusal as `{"errors": [...]}` with a 200 of its own (`failedValidation()`), so what a refusal
        // is read by here is the errors and the rows, not the status code.
        $this->assertNotEmpty($response->json('errors'), 'one shop saved the same label twice');
        $this->assertSame(1, DB::table('vendor_withdraw_method_infos')->where('user_id', self::SELLER)->count());
    }

    /** The write was refused before this change too, by the controller's ownership check; what changes is that both refusals are now the same one. */
    public function test_another_shops_details_cannot_be_named_in_an_update(): void
    {
        DB::table('vendor_withdraw_method_infos')->insert([
            'id' => self::OTHER_SHOPS_DETAILS, 'user_id' => self::OTHER_SELLER, 'withdraw_method_id' => self::OFFERED,
            'method_name' => 'Their bank', 'method_info' => json_encode(['iban' => 'SA-THEIRS']), 'is_active' => 1, 'is_default' => 1,
        ]);

        $response = $this->sellerApi('POST', 'payment-information/update', [
            'id' => self::OTHER_SHOPS_DETAILS, 'withdraw_method_id' => self::OFFERED, 'method_name' => 'Taken over',
            'method_info' => ['iban' => 'SA-MINE'], 'is_active' => 1,
        ]);

        $this->assertNotEmpty($response->json('errors'), "another shop's details were accepted for an update");
        $this->assertSame('Their bank', DB::table('vendor_withdraw_method_infos')->where('id', self::OTHER_SHOPS_DETAILS)->value('method_name'));
    }

    /** @return array{is_default: int, is_active: int}|null */
    private function usabilityOf(string $label): ?array
    {
        $row = DB::table('vendor_withdraw_method_infos')->where('method_name', $label)->first();

        return $row === null ? null : ['is_default' => (int) $row->is_default, 'is_active' => (int) $row->is_active];
    }

    /** The same details through whichever surface: the app's route with its token, or the panel's route signed in as the shop. */
    private function saveDetails(string $surface, string $label, int $methodId): TestResponse
    {
        $payload = [
            'withdraw_method_id' => $methodId,
            'method_name' => $label,
            'method_info' => ['iban' => 'SA-' . strtoupper(str_replace(' ', '-', $label))],
        ];

        if ($surface === 'app') {
            return $this->sellerApi('POST', 'payment-information/add', $payload);
        }

        return $this->actingAs((new Seller())->forceFill(['id' => self::SELLER, 'f_name' => 'Seller 1']), 'seller')
            ->post('/vendor/shop/payment-information/add', $payload);
    }

    private function createPayoutDetailTables(): void
    {
        $this->createSellerApiTable('withdrawal_methods', function (Blueprint $table) {
            $table->string('method_name')->nullable();
            $table->text('method_fields')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('vendor_status')->default(true);
            $table->timestamps();
        });
        $this->createSellerApiTable('shops', function (Blueprint $table) {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('name')->nullable();
            $table->json('setup_guide')->nullable();
            $table->timestamps();
        });
        $this->createSellerApiTable('vendor_withdraw_method_infos', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('withdraw_method_id');
            $table->string('method_name');
            $table->json('method_info')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }
}
