<?php

namespace Tests\Feature\Payments;

use App\Services\Payments\GatewayCurrencySupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * An operator turns the gateway-currency refusal on from the panel, and the payment it governs changes (D2-V1).
 *
 * The rule was built, proven and shipped off, and the only way to turn it on was a row typed into `business_settings`
 * by hand. A decision about what a customer is charged that no operator can reach is not a feature of the platform: it
 * is code that happens to be in the repository. This is the screen, and what matters about it is not the markup but
 * that the thing it writes is the thing the payment reads -- so the measurement here goes all the way through, from
 * the panel's own route to what the gateway is asked to take on the customer's route.
 *
 * The page's own rendering is NOT asserted here. It needs the whole admin layout and the tables behind it, which is a
 * different test's subject; what is asserted is that the template posts to this route and shows the stored value, and
 * that the route carries the panel's gates.
 */
class AnOperatorSwitchesTheCurrencyRefusalOnTest extends PaymentCurrencyTestCase
{
    /** The panel's own route, as the switch posts to it. */
    private const PANEL_ROUTE = '/admin/third-party/payment-method/currency-refusal';

    private const APP_PAYMENT = '/api/v1/digital-payment';

    private const VIEW = 'resources/views/admin-views/third-party/payment-method/index.blade.php';

    /** The card's first line and the block that follows it, which bound the part of the page this switch owns. */
    private const CARD_OPENS = '{{-- D2-V1: refuse a currency the chosen gateway cannot take';

    private const INFO_BOX = '<div class="bg-warning bg-opacity-10 fs-12 px-12 py-10 text-dark rounded mb-3">';

    /** Takes Bangladeshi Taka and nothing else, so it cannot take the Riyal this cart is priced in. */
    private const ONE_CURRENCY_GATEWAY = 'ssl_commerz';

    private function theOperatorSwitchesItTo(string $status): void
    {
        $this->withoutMiddleware()->post(self::PANEL_ROUTE, ['status' => $status])
            ->assertRedirect(route('admin.third-party.payment-method.index'));

        // The panel writes through the repository, which drops the settings cache. The tax set-up this suite's
        // fixtures put in the same cache goes with it, and the order code reads that, so it is put back here.
        $this->useTaxIncludedPrices();
    }

    private function storedValue(): mixed
    {
        return DB::table('business_settings')->where('type', GatewayCurrencySupport::SETTING)->value('value');
    }

    public function test_the_switch_is_off_until_the_operator_turns_it_on_and_off_again(): void
    {
        $this->aMultiCurrencyStore();
        $this->assertFalse(app(GatewayCurrencySupport::class)->enabled(), 'the refusal was on before anybody asked for it');

        $this->theOperatorSwitchesItTo('1');
        $this->assertSame('1', $this->storedValue(), 'the panel wrote something the guard does not read as on');
        $this->assertTrue(app(GatewayCurrencySupport::class)->enabled());

        // A checkbox nobody ticked is not in the request at all, which is the shape the browser really posts.
        $this->withoutMiddleware()->post(self::PANEL_ROUTE)->assertRedirect(route('admin.third-party.payment-method.index'));
        $this->assertSame('0', $this->storedValue());
        $this->assertFalse(app(GatewayCurrencySupport::class)->enabled(), 'the operator could not turn it back off');
    }

    /** Anything that is not the flag reads as off, and the panel never writes anything else. */
    public function test_the_panel_writes_a_flag_and_not_whatever_was_posted(): void
    {
        $this->aMultiCurrencyStore();

        foreach (['yes', '2', 'on', '[]'] as $posted) {
            $this->withoutMiddleware()->post(self::PANEL_ROUTE, ['status' => $posted]);

            $this->assertContains($this->storedValue(), ['0', '1'], "the panel stored the posted '{$posted}' verbatim");
        }
    }

    /**
     * THE MEASUREMENT THAT MATTERS: the payment changes because the operator used the screen.
     *
     * Before the switch, a cart priced at 375 Riyal paid through a gateway that takes only Taka is handed over as
     * 11,000 BDT -- the currency the gateway declares, converted at the stored rate, which the customer never chose.
     * After the operator turns the refusal on from the panel and nothing else changes, the same payment is refused
     * before anything is written. Both halves are driven through the customer's own route.
     */
    public function test_the_payment_the_switch_governs_changes_when_the_operator_uses_the_panel(): void
    {
        $this->aMultiCurrencyStore();

        $this->startsAPayment()->assertOk();
        $this->assertSame(['currency' => 'BDT', 'amount' => 11000.0], $this->theCharge(), 'the base behaviour moved');

        DB::table('payment_requests')->delete();
        $this->theOperatorSwitchesItTo('1');

        $this->startsAPayment()->assertStatus(403);
        $this->assertSame(0, $this->paymentRequests(), 'the refusal the operator asked for did not reach the payment');
    }

    /** And back off again from the same screen: an operator who changes their mind is where a switch earns its name. */
    public function test_turning_it_off_again_puts_the_payment_back_exactly_as_it_was(): void
    {
        $this->aMultiCurrencyStore();
        $this->theOperatorSwitchesItTo('1');
        $this->startsAPayment()->assertStatus(403);

        $this->theOperatorSwitchesItTo('0');

        $this->startsAPayment()->assertOk();
        $this->assertSame(['currency' => 'BDT', 'amount' => 11000.0], $this->theCharge());
    }

    /**
     * The route is inside the panel's own gates, which is the only reason a one-row global switch may be written from
     * a screen at all: the same gates that stand between an employee and every gateway's credentials.
     */
    public function test_the_route_carries_the_panels_gates(): void
    {
        $route = Route::getRoutes()->getByName('admin.third-party.payment-method.currency-refusal');

        $this->assertNotNull($route, 'the switch posts to a route that is not declared');
        $this->assertSame(['POST'], array_values(array_diff($route->methods(), ['HEAD'])));

        $middleware = $route->gatherMiddleware();
        $this->assertContains('module:3rd_party_setup', $middleware, 'an employee without the payment module could write it');
        $this->assertContains('admin', $middleware, 'the route is not behind the panel guard');
    }

    /** The screen itself: one form, posting to that route, showing what is stored rather than a fixed state. */
    public function test_the_page_carries_the_switch_and_shows_what_is_stored(): void
    {
        $template = (string) file_get_contents(base_path(self::VIEW));

        $this->assertStringContainsString("route('admin.third-party.payment-method.currency-refusal')", $template);
        $this->assertStringContainsString('$currencyRefusal', $template, 'the switch does not read the stored value');
        $this->assertStringContainsString('refuse_a_payment_in_a_currency_the_gateway_cannot_take', $template);
    }

    /**
     * Every word the switch shows has a text in English and in the three Arabic locales the six markets read.
     *
     * The keys are read out of the card itself rather than listed here, so a sentence added to it tomorrow is covered
     * without this test being edited. Only the card: the rest of the page carries keys from before this work, and some
     * of them have no text in any locale -- a gap this does not adopt, and does not hide either.
     */
    public function test_the_screens_sentences_have_a_text_where_the_markets_read_them(): void
    {
        $template = (string) file_get_contents(base_path(self::VIEW));
        $card = explode(self::INFO_BOX, explode(self::CARD_OPENS, $template)[1] ?? '')[0] ?? '';
        preg_match_all("/translate\('([a-z_A-Z]+)'\)/", $card, $found);
        $keys = array_values(array_unique($found[1]));

        $this->assertGreaterThanOrEqual(6, count($keys), 'the card was not found in the page, so this test is measuring nothing');

        foreach (['en', 'ae', 'ks', 'sa'] as $locale) {
            $messages = require base_path("resources/lang/{$locale}/new-messages.php");

            foreach ($keys as $key) {
                $this->assertArrayHasKey($key, $messages, "{$locale} has no text for {$key}, so translate() will write one into the tracked file");
            }
        }
    }

    /**
     * The page is handed the stored value, so the switch it draws is the state the platform is really in.
     *
     * Asked of the controller rather than of the rendered page: the template reads `$currencyRefusal ?? false`, which
     * means a controller that stopped passing it would draw an OFF switch on a store where the refusal was ON, and no
     * assertion about the template's text could see that.
     */
    public function test_the_page_is_handed_the_stored_value(): void
    {
        $this->aMultiCurrencyStore();
        $this->anAddonSettingsTable();

        $this->assertFalse($this->pageData()['currencyRefusal'], 'the page was told the refusal was on');

        $this->theOperatorSwitchesItTo('1');

        $this->assertTrue($this->pageData()['currencyRefusal'], 'the page would draw an off switch on a store that refuses');
    }

    /** @return array<string, mixed> what the payment-method page is handed. */
    private function pageData(): array
    {
        // The add-on route table is written into the config at boot from the database; a test boots without it, and the
        // page's own `getVacationData()` walks it unguarded.
        config(['addon_admin_routes' => config('addon_admin_routes') ?? []]);

        $view = app(\App\Http\Controllers\Admin\ThirdParty\PaymentMethodController::class)->index(request());

        return $view->getData();
    }

    /** The gateway rows the page lists. One is enough: this test is about the switch beside them, not about them. */
    private function anAddonSettingsTable(): void
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('addon_settings')) {
            return;
        }

        \Illuminate\Support\Facades\Schema::create('addon_settings', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('live');
            $table->boolean('is_active')->default(false);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });

        DB::table('addon_settings')->insert([
            'id' => 'a0000000-0000-4000-8000-000000000001', 'key_name' => self::ONE_CURRENCY_GATEWAY,
            'settings_type' => 'payment_config', 'mode' => 'live', 'is_active' => 0,
            'live_values' => '{}', 'test_values' => '{}', 'additional_data' => null,
        ]);
    }

    /** @return \Illuminate\Testing\TestResponse the payment the phone starts, priced in Riyal. */
    private function startsAPayment()
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->aCartReadyToPay($customer->id);

        return $this->asCustomer($customer)->postJson(self::APP_PAYMENT, [
            'payment_method' => self::ONE_CURRENCY_GATEWAY, 'payment_platform' => 'app', 'payment_request_from' => 'app',
            'customer_id' => $customer->id, 'is_guest' => 0, 'address_id' => $address->id,
            'current_currency_code' => 'SAR',
        ]);
    }
}
