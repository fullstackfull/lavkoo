<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\Currency;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The wire half of the panel's one AJAX form handler: a refusal has to be TELLABLE from a success in the answer itself.
 *
 * `Admin\Settings\CurrencyController::status` refuses to switch off the only currency still active, and it refuses with HTTP 200 and
 * `['status' => 0]` -- not a 4xx. Every one of the 33 `.no-reload-form` forms in the admin panel is answered that way, because when they
 * were written their shared handler had a `success` callback and nothing else, so a 4xx would have shown the operator nothing at all.
 *
 * The handler now reads the answer (`public/assets/backend/admin/js/custom.js`, and
 * `tests/Unit/Ci/EveryPanelFormHandlerReadsTheAnswerItShowsTest` keeps it reading it), so what this test pins is the other side of that
 * contract: the refusal and the success differ on the wire, and the refusal writes nothing. Before the handler was fixed an operator who
 * tried to disable their last currency was shown "You can not disable all currencies." as a GREEN SUCCESS toast.
 *
 * Four more admin routes answer a refusal the same way and are reached from the same class of form:
 *
 *   admin.reviews.status                             `['status' => 0]` review_not_found -- driven by TheAdminReviewWritesSayWhenThereIsNoSuchReviewTest
 *   admin.delivery-man.emergency-contact.ajax-...    `['fail' => 1]`   access_Denied    -- driven by TheAdminEmergencyContactWritesSayWhenThereIsNoSuchContactTest
 *   admin.deal.clearance-sale.status-update          `['status' => 0]` please_setup_the_configuration_first
 *   admin.deal.clearance-sale.product-status-update  `['status' => 0]` Your_products_unit_price_is_lower_then_offer_price, and a 404 beside it
 *
 * The two clearance rows are measured by reading `Admin\Promotion\ClearanceSaleController` and are NOT driven here: each needs a
 * clearance world this file does not build. They are listed so the next reader knows the set is five, not three.
 *
 * `status`'s second refusal -- a payment gateway that depends on this currency alone -- is past the count check and needs the settings
 * table, the gateway list and the paged currency read, so it is not driven here either. The first refusal returns before any of that,
 * which is why it is the one this file can pin cheaply.
 */
class TheAdminCurrencySwitchAnswersItsRefusalAsARefusalTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const ONLY_ACTIVE_CURRENCY = 1;
    private const A_CURRENCY_ALREADY_OFF = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();

        // The second refusal reads the active gateways, so the table has to be there for the switch-off path to run at all.
        // Declared as `tests/Support/BuildsApiConfigWorld` declares it, which the inline-fixture gate measures against production.
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        DB::table('currencies')->insert([
            ['id' => self::ONLY_ACTIVE_CURRENCY, 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => 1, 'status' => 1],
            ['id' => self::A_CURRENCY_ALREADY_OFF, 'name' => 'Kuwaiti Dinar', 'symbol' => 'KWD', 'code' => 'KWD', 'exchange_rate' => 1, 'status' => 0],
        ]);

        // The request middleware of the shell needs the installation database, which this test does not build; the controller under test does not.
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ActivationCheckMiddleware::class, MaintenanceModeMiddleware::class,
            ModulePermissionMiddleware::class,
        ]);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_switching_off_the_last_active_currency_is_answered_as_a_refusal(): void
    {
        $response = $this->postJson('/admin/system-setup/currency/status', ['id' => self::ONLY_ACTIVE_CURRENCY, 'status' => 0]);

        $response->assertOk();
        $this->assertSame(0, $response->json('status'), message: 'the refusal is indistinguishable from a success in the answer');
        $this->assertNotSame('', (string) $response->json('message'), message: 'the refusal carries no sentence for the toast to show');
    }

    public function test_the_last_active_currency_is_still_active_after_the_refusal(): void
    {
        $this->postJson('/admin/system-setup/currency/status', ['id' => self::ONLY_ACTIVE_CURRENCY, 'status' => 0]);

        $this->assertTrue(
            Currency::query()->findOrFail(self::ONLY_ACTIVE_CURRENCY)->status,
            message: 'the switch wrote the change it answered a refusal to',
        );
    }

    public function test_switching_a_currency_on_is_answered_as_a_success_and_written(): void
    {
        $response = $this->postJson('/admin/system-setup/currency/status', ['id' => self::A_CURRENCY_ALREADY_OFF, 'status' => 1]);

        $response->assertOk();
        $this->assertSame(1, $response->json('status'), message: 'a success is not answered with a truthy status, so the toast cannot tell the two apart');
        $this->assertTrue(Currency::query()->findOrFail(self::A_CURRENCY_ALREADY_OFF)->status);
    }

    public function test_a_second_currency_being_on_is_what_the_refusal_counts_not_the_row_being_there(): void
    {
        DB::table('currencies')->where('id', self::A_CURRENCY_ALREADY_OFF)->update(['status' => 1]);

        $response = $this->postJson('/admin/system-setup/currency/status', ['id' => self::A_CURRENCY_ALREADY_OFF, 'status' => 0]);

        // Asserted before the status: without it a 500 answers `null`, which is "not 0" and would pass this test having proved nothing.
        // It did, until `addon_settings` was built here -- the switch-off path reads the active gateways past the count check.
        $this->assertSame(200, $response->getStatusCode(), message: 'the switch did not answer at all: ' . $response->getContent());
        $this->assertSame(
            1,
            $response->json('status'),
            message: 'the last-currency refusal fired while a second currency was still active',
        );
        $this->assertFalse(Currency::query()->findOrFail(self::A_CURRENCY_ALREADY_OFF)->status);
    }
}
