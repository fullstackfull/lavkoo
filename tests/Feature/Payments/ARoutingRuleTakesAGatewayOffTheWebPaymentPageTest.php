<?php

namespace Tests\Feature\Payments;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\PaymentRoutingRule;
use Illuminate\Support\Facades\Schema;
use Tests\Support\DrivesTheWebsitesPaymentPage;

/**
 * A routing rule that hides a gateway takes it off the WEBSITE's payment page (D2-06).
 *
 * The three other surfaces of this rule were driven and this one never was. `WebController::resolvePaymentGateways`
 * has applied the rules since the hook was written, and the criterion's own evidence note said what was missing in
 * five words: "no test with a rule". So the one surface a customer actually chooses a method ON was the one nobody
 * had measured with a rule in the table -- and a list is where a refusal belongs, because a refusal at the submit
 * is a customer who picked a method, waited, and was sent back.
 *
 * **What this drives is the PAGE, and the figure read is the list the page was handed.** The request is a real GET
 * of `/checkout-payment` as a signed-in customer with a cart and an address in the session; the controller, its
 * rule application and the view's composers all run, and the assertion is on `payment_gateways_list` -- the
 * collection the payment view iterates.
 *
 * **The template itself is not compiled** (`RendersNoViews`), and that is a stated limit rather than a convenience.
 * Two reasons. The markup is a theme's business and the two themes of this platform print this list differently --
 * the auction-UI rule in this repository exists for exactly that -- so what must hold of BOTH is that a hidden
 * gateway is not in the list they are given, which is what is measured. And a real compile here would measure the
 * wrong thing anyway: `AppServiceProvider` shares `web_config`, which every website template reads, only when the
 * application is NOT running in the console, and a PHPUnit process is; a test that stubbed `web_config` to get past
 * that would be asserting its own stub. What this does NOT cover, therefore, is that the template renders -- which
 * is a theme regression and is not what D2-06 asks.
 *
 * The destination is read from the address in the session, which is the only place the page can read it from --
 * nothing in a GET of the payment page says where the parcel goes. That is also what makes the country cases here
 * different from the config answer's: `/api/v1/config` is asked before there is an address and must therefore leave
 * a country-bound rule alone, while this page has the address in hand.
 */
class ARoutingRuleTakesAGatewayOffTheWebPaymentPageTest extends PaymentCurrencyTestCase
{
    use DrivesTheWebsitesPaymentPage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aSingleCurrencyStore();
        $this->buildTheWebPaymentPageWorld();

        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    private function aRule(array $overrides = []): PaymentRoutingRule
    {
        // $overrides FIRST: PHP's array union keeps the left operand's value for a duplicate key.
        return PaymentRoutingRule::create($overrides + [
            'name' => 'test rule',
            'gateway_code' => self::GATEWAY,
            'action' => PaymentRoutingRule::ACTION_HIDE,
            'status' => PaymentRoutingRule::STATUS_ACTIVE,
            'priority' => 10,
        ]);
    }

    // ---------------------------------------------------------------- the control

    public function test_with_no_rule_the_page_offers_every_switched_on_gateway(): void
    {
        $offered = $this->theGatewaysOfferedOnThePage();

        $this->assertContains(self::GATEWAY, $offered);
        $this->assertContains(self::OTHER_GATEWAY, $offered);
    }

    public function test_nothing_is_hidden_before_the_rules_table_exists(): void
    {
        Schema::drop('payment_routing_rules');

        $this->assertContains(self::GATEWAY, $this->theGatewaysOfferedOnThePage());
    }

    // ---------------------------------------------------------------- the rule the criterion names

    /**
     * The criterion's own case: a rule hiding a gateway FOR A DESTINATION COUNTRY, and the destination read from
     * the address the order is being delivered to.
     */
    public function test_a_rule_hiding_a_gateway_for_the_destination_country_takes_it_off_the_page(): void
    {
        $this->aRule(['country' => 'Kuwait']);

        $offered = $this->theGatewaysOfferedOnThePage(addressCountry: 'KW');

        $this->assertNotContains(self::GATEWAY, $offered, 'a gateway a rule hides for this destination was still offered');
        $this->assertContains(self::OTHER_GATEWAY, $offered, 'a rule naming one gateway hid another');
    }

    public function test_the_same_rule_leaves_another_destination_alone(): void
    {
        $this->aRule(['country' => 'Kuwait']);

        $this->assertContains(
            self::GATEWAY,
            $this->theGatewaysOfferedOnThePage(addressCountry: 'Saudi Arabia'),
            'a Kuwaiti rule hid the gateway from a Saudi order',
        );
    }

    /** A rule naming no country covers every destination, which is how every rule written before the column behaved. */
    public function test_a_rule_naming_no_country_hides_the_gateway_from_every_destination(): void
    {
        $this->aRule();

        $this->assertNotContains(self::GATEWAY, $this->theGatewaysOfferedOnThePage(addressCountry: 'KW'));
        $this->assertNotContains(self::GATEWAY, $this->theGatewaysOfferedOnThePage(addressCountry: 'Saudi Arabia'));
    }

    // ---------------------------------------------------------------- the rule that does not act

    public function test_an_inactive_rule_hides_nothing(): void
    {
        $this->aRule(['status' => 'inactive']);

        $this->assertContains(self::GATEWAY, $this->theGatewaysOfferedOnThePage());
    }

    /**
     * The rule names whichever gateway is NOT first without it, so the float is observable. A case naming a fixed
     * gateway would pass with the rules switched off entirely on one engine and fail on the other, because
     * `payment_gateways()` carries NO `order by`: the natural order is the engine's, and it is `paytabs` first on
     * SQLite and `stripe` first on MariaDB. That is read here rather than assumed, and it is written down in
     * coverage-gaps -- a page whose payment methods come back in a different order on a different server is not a
     * defect this criterion is about, but it is not nothing either.
     */
    public function test_a_prefer_rule_hides_nothing_and_floats_the_gateway_it_names(): void
    {
        $naturalOrder = $this->theGatewaysOfferedOnThePage();
        $notFirst = $naturalOrder[0] === self::GATEWAY ? self::OTHER_GATEWAY : self::GATEWAY;

        $this->aRule(['gateway_code' => $notFirst, 'action' => PaymentRoutingRule::ACTION_PREFER]);

        $offered = $this->theGatewaysOfferedOnThePage();

        $this->assertContains(self::GATEWAY, $offered, 'a prefer rule hid a gateway');
        $this->assertContains(self::OTHER_GATEWAY, $offered, 'a prefer rule hid a gateway');
        $this->assertSame($notFirst, $offered[0], 'a preferred gateway was not floated to the front of the page list');
    }

    // ---------------------------------------------------------------- judged with the cart in hand

    /**
     * The amount is the half the global config answer cannot judge, because it is asked before there is a cart. The
     * page has one: the order is charged as 100, so a band ending at 500 covers it and a band starting at 500 does
     * not.
     */
    public function test_an_amount_bound_rule_the_cart_falls_inside_takes_the_gateway_off_the_page(): void
    {
        $this->aRule(['max_amount' => 500]);

        $this->assertNotContains(self::GATEWAY, $this->theGatewaysOfferedOnThePage());
    }

    public function test_an_amount_bound_rule_the_cart_falls_outside_leaves_the_gateway_on_the_page(): void
    {
        $this->aRule(['min_amount' => 500]);

        $this->assertContains(self::GATEWAY, $this->theGatewaysOfferedOnThePage());
    }
}
