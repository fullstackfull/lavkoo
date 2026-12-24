<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Services\Payments\Bnpl\BnplAmountRange;
use App\Services\Payments\Bnpl\BnplEligibility;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\GatewayCapabilityRegistry;
use Tests\Support\DrivesABnplPayment;
use Tests\TestCase;

/**
 * The amount-range half of "a BNPL method is offered only where the storefront's account has it enabled for the
 * order's CURRENCY AND AMOUNT RANGE" (D2-09, first criterion).
 *
 * Before {@see BnplAmountRange} this clause had no mechanism at all: the capability register answered the currency
 * half and nothing answered the amount half, so a confirmed market would have offered instalments on a 2-riyal order
 * and on a 200,000-riyal one alike.
 *
 * The direction of every default is the point, and each is a case here: an absent range, a range that names no
 * limits for the order's currency, and a range that cannot be read are all **not eligible**, never unbounded. The
 * limits are the provider's own figures, they arrive with the Q-33 confirmation, and a mechanism that treated their
 * absence as permission would make obtaining them optional.
 *
 * The limits used below are invented for the test and are nobody's published figures.
 *
 * The other half of an offer, the storefront's own account and an adapter for its provider, is there in every case here, so that the amount is
 * the only question left; {@see TheMethodIsOfferedOnlyThroughTheStorefrontsOwnAccountTest} is about those two.
 */
class ARecordedAmountRangeDecidesWhatIsOfferedTest extends TestCase
{
    use DrivesABnplPayment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropTheAccountsWithTheProvider();
        $this->aProvider();
        $this->anAccountWithTheProvider('SA');
        $this->anAccountWithTheProvider('KW');

        config([
            'gcc.payments.bnpl.mode' => BnplMode::PREPARED,
            'gcc.payments.capabilities.mode' => GatewayCapabilityRegistry::ENFORCE,
            // A market whose provider confirmation has arrived, so that the only question left is the amount.
            'gcc.payments.capabilities.gateways.tabby.SA' => [
                'confirmed' => true,
                'provider' => 'a provider who confirmed in writing',
                'confirmed_on' => '2026-11-01',
                'currencies' => ['SAR'],
                'methods' => ['bnpl'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->dropTheAccountsWithTheProvider();

        parent::tearDown();
    }

    private function withRange(array $limits): void
    {
        config(['gcc.payments.bnpl.amount_ranges' => ['tabby' => ['SA' => $limits]]]);
    }

    private function eligibility(): BnplEligibility
    {
        return app(BnplEligibility::class);
    }

    public function test_an_amount_inside_the_recorded_range_is_offered_and_the_bounds_are_inclusive(): void
    {
        $this->withRange(['SAR' => ['minimum' => '100.00', 'maximum' => '5000.00']]);

        foreach (['100.00', '100.01', '2500.00', '4999.99', '5000.00'] as $amount) {
            $this->assertTrue(
                $this->eligibility()->offers('tabby', 'SA', 'SAR', $amount),
                $amount . ' is inside the recorded range, bounds included',
            );
        }
    }

    public function test_an_amount_outside_the_recorded_range_is_not_offered_and_says_which_end(): void
    {
        $this->withRange(['SAR' => ['minimum' => '100.00', 'maximum' => '5000.00']]);

        $this->assertSame(BnplAmountRange::BELOW_MINIMUM, $this->eligibility()->refusalFor('tabby', 'SA', 'SAR', '99.99'));
        $this->assertSame(BnplAmountRange::ABOVE_MAXIMUM, $this->eligibility()->refusalFor('tabby', 'SA', 'SAR', '5000.01'));
        $this->assertFalse($this->eligibility()->offers('tabby', 'SA', 'SAR', '0.00'));
        $this->assertFalse($this->eligibility()->offers('tabby', 'SA', 'SAR', '200000.00'));
    }

    public function test_a_range_is_read_by_exact_decimal_so_a_third_place_is_not_rounded_into_eligibility(): void
    {
        config(['gcc.payments.capabilities.gateways.tabby.KW' => [
            'confirmed' => true,
            'provider' => 'a provider who confirmed in writing',
            'confirmed_on' => '2026-11-01',
            'currencies' => ['KWD'],
            'methods' => ['bnpl'],
        ]]);
        config(['gcc.payments.bnpl.amount_ranges' => ['tabby' => ['KW' => ['KWD' => ['minimum' => '10.000', 'maximum' => '500.000']]]]]);

        $this->assertSame(BnplAmountRange::BELOW_MINIMUM, $this->eligibility()->refusalFor('tabby', 'KW', 'KWD', '9.999'));
        $this->assertTrue($this->eligibility()->offers('tabby', 'KW', 'KWD', '10.000'));
        $this->assertSame(BnplAmountRange::ABOVE_MAXIMUM, $this->eligibility()->refusalFor('tabby', 'KW', 'KWD', '500.001'));
    }

    /** A provider confirms a COUNTRY and records its limits for it, so every shop of that country is offered the same and none of them is a cell of its own. */
    public function test_a_second_shop_in_a_country_is_offered_what_was_confirmed_for_the_country(): void
    {
        $this->withRange(['SAR' => ['minimum' => '100.00', 'maximum' => '5000.00']]);
        config(['gcc.storefronts.countries.XA' => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA']]);

        $this->assertTrue($this->eligibility()->offers('tabby', 'XA', 'SAR', '100.00'));
        $this->assertSame(BnplAmountRange::BELOW_MINIMUM, $this->eligibility()->refusalFor('tabby', 'XA', 'SAR', '99.99'));
        $this->assertSame(['SA', 'AE', 'KW', 'QA', 'BH', 'OM'], app(BnplMode::class)->markets());
    }

    public function test_a_currency_the_range_does_not_name_is_refused_by_that_absence(): void
    {
        $this->withRange(['SAR' => ['minimum' => '100.00', 'maximum' => '5000.00']]);

        $this->assertSame(
            BnplAmountRange::NO_RANGE_FOR_CURRENCY,
            app(BnplAmountRange::class)->refusalFor('tabby', 'SA', 'AED', '500.00'),
            'a provider confirmed for a market in riyals does not become eligible in dirhams by having no dirham limits',
        );
    }

    public function test_a_range_that_cannot_be_read_refuses_and_says_so_rather_than_guessing(): void
    {
        foreach ([
            'no figures at all' => ['SAR' => []],
            'only a floor' => ['SAR' => ['minimum' => '100.00']],
            'only a ceiling' => ['SAR' => ['maximum' => '5000.00']],
            'words instead of figures' => ['SAR' => ['minimum' => 'a hundred', 'maximum' => 'five thousand']],
            'a floor above its ceiling, which is a typo' => ['SAR' => ['minimum' => '5000.00', 'maximum' => '100.00']],
        ] as $what => $limits) {
            $this->withRange($limits);

            $this->assertFalse($this->eligibility()->offers('tabby', 'SA', 'SAR', '500.00'), $what . ' must not be offered');
            $this->assertContains(
                app(BnplAmountRange::class)->refusalFor('tabby', 'SA', 'SAR', '500.00'),
                [BnplAmountRange::UNREADABLE, BnplAmountRange::NO_RANGE_FOR_CURRENCY, BnplAmountRange::NO_RANGE],
                $what . ' is reported, not guessed at',
            );
        }
    }

    public function test_a_market_with_no_recorded_range_is_refused_even_when_a_sibling_market_has_one(): void
    {
        $this->withRange(['SAR' => ['minimum' => '100.00', 'maximum' => '5000.00']]);
        config(['gcc.payments.capabilities.gateways.tabby.AE' => [
            'confirmed' => true,
            'provider' => 'a provider who confirmed in writing',
            'confirmed_on' => '2026-11-01',
            'currencies' => ['AED'],
            'methods' => ['bnpl'],
        ]]);

        $this->assertTrue($this->eligibility()->offers('tabby', 'SA', 'SAR', '500.00'), 'Saudi Arabia has limits');
        $this->assertSame(
            BnplAmountRange::NO_RANGE,
            $this->eligibility()->refusalFor('tabby', 'AE', 'AED', '500.00'),
            'and the Emirates, confirmed but with no limits written down, is still refused',
        );
    }

    public function test_the_readiness_report_names_the_cells_an_operator_still_has_to_obtain(): void
    {
        $this->withRange(['SAR' => ['minimum' => '100.00', 'maximum' => '5000.00']]);

        $rows = $this->eligibility()->readiness('SAR', '500.00');
        $byCell = [];
        foreach ($rows as $row) {
            $byCell[$row['gateway'] . '/' . $row['country']] = $row['refusal'];
        }

        $this->assertNull($byCell['tabby/SA'], 'the one cell that is confirmed and ranged is ready');
        $this->assertSame(GatewayCapabilityRegistry::NOT_CONFIRMED, $byCell['tabby/KW'], 'and every other names what is missing');
        $this->assertSame(GatewayCapabilityRegistry::NOT_CONFIRMED, $byCell['tamara/SA']);
        $this->assertCount(12, $rows, 'two providers across six markets');
    }

    public function test_the_recorded_markets_of_a_gateway_are_readable_for_the_report(): void
    {
        config(['gcc.payments.bnpl.amount_ranges' => ['tabby' => [
            'SA' => ['SAR' => ['minimum' => '100.00', 'maximum' => '5000.00']],
            'KW' => ['KWD' => ['minimum' => '10.000', 'maximum' => '500.000']],
            'AE' => [],
        ]]]);

        $this->assertSame(
            ['KW' => ['KWD'], 'SA' => ['SAR']],
            app(BnplAmountRange::class)->recordedMarketsOf('tabby'),
            'a market whose range is empty is not recorded, which is what the report has to show',
        );
        $this->assertSame([], app(BnplAmountRange::class)->recordedMarketsOf('tamara'));
    }
}
