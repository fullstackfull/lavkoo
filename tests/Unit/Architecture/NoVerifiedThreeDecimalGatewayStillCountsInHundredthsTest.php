<?php

namespace Tests\Unit\Architecture;

use App\Services\Payments\ThreeDecimalGateways;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A gateway named in `gcc.storefronts.currency.verified_three_decimal_gateways` must not still be counting money in hundredths (D2-V1).
 *
 * The list is what lets a three-decimal currency -- the dinar of Kuwait, the dinar of Bahrain, the rial of Oman -- reach a gateway at all:
 * {@see ThreeDecimalGateways} refuses every other gateway, at the start of a payment and when a market is judged ready to sell. Putting a
 * gateway into it is therefore the one act that opens a dinar payment, and it is a claim about the PROVIDER: that their API takes the dinar
 * in fils.
 *
 * **What no runtime check can ask is whether OUR OWN CODE for that gateway was moved.** A gateway added to the list while its own code still
 * multiplies by a hardcoded hundred would pass every check there is and ask for a tenth of the price: a basket of 10.234 KWD charged as
 * 1,023 fils, which is 1.023 dinars. `ThreeDecimalGateways` asks whether the shared arithmetic is counting in the currency's own places; it
 * cannot ask whether a particular gateway is using that arithmetic. This test is that half, and it reads text, so it proves nothing about
 * what the code DOES -- {@see \Tests\Feature\Payments\AGatewayIsToldTheAmountInItsCurrencysMinorUnitTest} is what does that, for the one
 * gateway that has been moved.
 *
 * **THE SCOPE IS STATED BECAUSE A CENSUS OF ONE DIRECTORY IS NOT A CENSUS OF THE PLATFORM'S GATEWAY MONEY.** An earlier version of this test
 * scanned `app/Http/Controllers/Payment_Methods` alone and reported four gateways at seven sites. Widening it to the whole gateway money
 * surface found two more sites that the controller directory does not hold: a SECOND Paystack controller in `app/Packages`, and the
 * acceptance comparison of MyFatoorah, which is a different failure from an undercharge and is recorded as such below.
 *
 * **Stripe is the measured reason the list is a list and not a rule.** Its three-decimal currencies must be sent in the smallest unit
 * ROUNDED TO A MULTIPLE OF TEN, so even multiplying by a thousand would be wrong there. Bkash takes taka and RazorPay rupees, both of which
 * have two places, so a hundred is right for them today and wrong by construction the moment either is pointed at a dinar. None of those is
 * a fact a repository may infer, which is why nothing here CHANGES an arithmetic: it refuses to let the list be opened for a gateway whose
 * arithmetic nobody has moved.
 */
class NoVerifiedThreeDecimalGatewayStillCountsInHundredthsTest extends TestCase
{
    /**
     * Where this platform converts a money amount for a payment gateway. Three roots, not one: the gateway controllers, the packages
     * directory (which holds a gateway controller of its own), and the one gateway that was given its own money class.
     */
    private const MONEY_SURFACE = [
        'app/Http/Controllers/Payment_Methods',
        'app/Packages',
        'app/Services/MyFatoorah',
    ];

    /**
     * The gateways whose outbound amount and whose confirmation comparison both read the shared arithmetic.
     *
     * Both halves, because they are one rule: charge 10,234 fils and compare against 1,023 and no dinar payment ever settles -- the gateway
     * holds the money and the order is never placed, which is worse than the undercharge. {@see \App\Services\Payments\CurrencyMinorUnit}
     * records that as the reason the confirmation reader moved in the same commit as the charge.
     *
     * @var array<string, string> gateway key => the controller file that must read it
     */
    private const COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT = [
        'paymob_accept' => 'app/Http/Controllers/Payment_Methods/PaymobController.php',
    ];

    /**
     * The hardcoded hundreds that are still there, measured file by file and line by line on 2026-12-04.
     *
     * A line number is recorded so a move is noticed rather than tolerated, and the whole set is asserted so a gateway that grows one is
     * named instead of slipping in behind the others.
     *
     * @var array<string, array<string, list<int>>> gateway key => file => lines
     */
    private const STILL_COUNTS_IN_HUNDREDTHS = [
        'bkash' => ['app/Http/Controllers/Payment_Methods/BkashPaymentController.php' => [217, 218]],
        'paystack' => [
            'app/Http/Controllers/Payment_Methods/PaystackController.php' => [69],
            // A SECOND Paystack controller, unrouted as of 2026-12-04 -- `routes/web/routes.php` names the one above -- so it cannot charge
            // anybody a tenth today. It is recorded rather than ignored because it is exactly the file somebody wires up later, and the
            // hundred would ship with it. `test_the_unrouted_second_paystack_controller_is_still_unrouted` is the tripwire for that day.
            'app/Packages/PaystackGateway/NewPaystackController.php' => [71],
        ],
        'razor_pay' => ['app/Http/Controllers/Payment_Methods/RazorPayController.php' => [191, 237]],
        'stripe' => ['app/Http/Controllers/Payment_Methods/StripePaymentController.php' => [80, 158]],
        // NOT an outbound amount, and the difference matters. MyFatoorah is handed a DECIMAL amount, so nothing here multiplies the charge by
        // a hundred and no undercharge of a tenth is possible on this path. What counts in hundredths is the ACCEPTANCE COMPARISON:
        // `App\Services\MyFatoorah\Money` converts both sides to whole halalas before comparing, which for a three-decimal currency is a
        // tolerance of TEN fils rather than one -- so a dinar payment short by up to five fils reads as exact, and `greaterThan` cannot see
        // an overpayment under ten. `PaymentVerificationService` decides whether a payment is accepted with it and
        // `PaymentInitiationService` reuses an existing attempt by it. A smaller error than a tenth of the basket and a real one, on the
        // accept path; recorded here, not fixed here, because changing how a payment is accepted is a financial change with its own evidence
        // to gather. Its effect is why `fatoorah` must stay out of the verified list, which this test enforces.
        'fatoorah' => ['app/Services/MyFatoorah/Money.php' => [49]],
    ];

    public function test_the_census_of_hardcoded_hundreds_is_still_the_census(): void
    {
        $expected = [];
        foreach (self::STILL_COUNTS_IN_HUNDREDTHS as $files) {
            foreach ($files as $file => $lines) {
                foreach ($lines as $line) {
                    $expected[] = $file . ':' . $line;
                }
            }
        }
        sort($expected);

        $found = [];
        foreach ($this->filesOfTheMoneySurface() as $file) {
            foreach ($this->linesOf($file) as $number => $line) {
                if (!$this->isAComment($line) && preg_match('/\*\s*100\b/', $line) === 1) {
                    $found[] = $file . ':' . $number;
                }
            }
        }
        sort($found);

        $this->assertSame(
            $expected,
            $found,
            "The hardcoded hundreds across " . implode(', ', self::MONEY_SURFACE) . " are not where this test recorded them.\n"
            . "A NEW one: move the amount to CurrencyMinorUnit::of() rather than recording it here -- a hundred is the dinar's answer "
            . "divided by ten.\n"
            . "One that MOVED or went away: update the line numbers, and take the gateway out of STILL_COUNTS_IN_HUNDREDTHS if it now "
            . "reads the shared arithmetic on both halves.\n"
            . "expected: " . implode(', ', $expected) . "\nfound:    " . implode(', ', $found),
        );
    }

    public function test_no_gateway_in_the_verified_list_still_counts_in_hundredths(): void
    {
        $this->assertSame(
            [],
            $this->gatewaysThatMayNotBeVerified($this->theConfiguredList()),
            'A gateway allowed to take a three-decimal currency still counts money in hundredths, so it is being asked for a tenth of the '
            . 'price or accepting a payment to the nearest ten fils. Move its amount AND its comparison to CurrencyMinorUnit::of() first.',
        );
    }

    /**
     * The rule itself, asked of lists this test supplies, because the configured list is EMPTY as the platform ships and a test over an
     * empty list asserts nothing at all.
     *
     * @param list<string> $verified
     * @param list<string> $refused
     */
    #[DataProvider('listsThatWouldBeOpened')]
    public function test_the_rule_names_a_gateway_whose_arithmetic_was_never_moved(array $verified, array $refused): void
    {
        $this->assertSame($refused, $this->gatewaysThatMayNotBeVerified($verified));
    }

    /** @return array<string, array{0: list<string>, 1: list<string>}> */
    public static function listsThatWouldBeOpened(): array
    {
        return [
            'the shipped list, which is empty' => [[], []],
            'the one gateway whose arithmetic was moved' => [['paymob_accept'], []],
            'Stripe, whose own three-decimal rule is not even a thousand' => [['stripe'], ['stripe']],
            'Bkash, right for the taka and wrong for the dinar' => [['bkash'], ['bkash']],
            'RazorPay' => [['razor_pay'], ['razor_pay']],
            'Paystack, which has two controllers and a hundred in each' => [['paystack'], ['paystack']],
            'MyFatoorah, the Kuwaiti gateway somebody would reach for first' => [['fatoorah'], ['fatoorah']],
            'the moved one beside two that were not' => [['paymob_accept', 'stripe', 'bkash'], ['bkash', 'stripe']],
            'a gateway with no arithmetic recorded either way' => [['foloosi'], ['foloosi']],
        ];
    }

    public function test_the_moved_gateway_reads_the_shared_arithmetic_on_both_halves(): void
    {
        foreach (self::COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT as $gateway => $file) {
            $source = file_get_contents($this->pathOf($file));

            $this->assertIsString($source, $file);
            $this->assertGreaterThanOrEqual(
                2,
                preg_match_all('/CurrencyMinorUnit::/', $source),
                "$gateway reads CurrencyMinorUnit fewer than twice in $file: the outbound amount and the confirmation comparison are one "
                . 'rule and a gateway that moved only one of them never settles a dinar payment at all.',
            );
            $this->assertSame(
                0,
                preg_match('/\*\s*100\b/', $source),
                "$gateway is recorded as moved and $file still holds a hardcoded hundred.",
            );
        }
    }

    /**
     * The one gateway with its own money class compares a dinar to the nearest ten fils, and that is why it is refused rather than verified.
     *
     * This ties the refusal to the MEASUREMENT instead of to an absence: `fatoorah` is not kept out of the verified list because nobody has
     * got round to it, but because `Money::minorUnits()` is `round($amount * 100)` and the two services that decide whether a payment is
     * accepted compare through it.
     */
    public function test_the_gateway_with_its_own_money_class_compares_a_dinar_to_the_nearest_ten_fils(): void
    {
        $money = $this->pathOf('app/Services/MyFatoorah/Money.php');
        $source = (string) file_get_contents($money);

        $this->assertStringContainsString(
            '* 100)',
            $source,
            'App\Services\MyFatoorah\Money no longer counts in hundredths. If its comparison now reads the currency\'s own places, take '
            . 'fatoorah out of STILL_COUNTS_IN_HUNDREDTHS and record what proves it.',
        );
        $this->assertArrayNotHasKey(
            'fatoorah',
            self::COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT,
            'fatoorah may not be recorded as moved while its money class compares in hundredths.',
        );

        foreach (['PaymentVerificationService.php', 'PaymentInitiationService.php'] as $service) {
            $this->assertStringContainsString(
                'Money::',
                (string) file_get_contents($this->pathOf('app/Services/MyFatoorah/' . $service)),
                "$service no longer decides anything with that money class, so this census entry needs re-reading.",
            );
        }
    }

    /**
     * The unrouted second Paystack controller is still unrouted.
     *
     * A hardcoded hundred in a file nothing can reach charges nobody, so this is not a defect today. The day somebody gives it a route it
     * becomes one, and this is the test that says so then rather than after a dinar basket has been charged at a tenth.
     */
    public function test_the_unrouted_second_paystack_controller_is_still_unrouted(): void
    {
        $routes = '';
        foreach ((array) glob($this->pathOf('routes/*/*.php')) as $file) {
            $routes .= (string) file_get_contents((string) $file);
        }
        foreach ((array) glob($this->pathOf('routes/rest_api/*/*.php')) as $file) {
            $routes .= (string) file_get_contents((string) $file);
        }

        $this->assertStringNotContainsString(
            'NewPaystackController',
            $routes,
            'App\Packages\PaystackGateway\NewPaystackController has been given a route and it multiplies the amount by a hardcoded '
            . 'hundred (line 71). Move it to CurrencyMinorUnit::of() before it can be reached, or delete it.',
        );
    }

    /**
     * The gateways of [verified] that may not be in that list: one still counting in hundredths, and one whose arithmetic is recorded
     * neither way, because a gateway nobody has looked at is not a gateway anybody has verified.
     *
     * @param list<string> $verified
     * @return list<string>
     */
    private function gatewaysThatMayNotBeVerified(array $verified): array
    {
        $refused = [];
        foreach ($verified as $gateway) {
            $key = (string) $gateway;
            if (!array_key_exists($key, self::COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT)) {
                $refused[] = $key;
            }
        }
        sort($refused);

        return $refused;
    }

    /**
     * The gateways `config/gcc.php` ships the list with, read from the file rather than through `config()`, which needs an application
     * these tests deliberately do not boot. An installation's own `.env` or cached config can hold more, which is why the rule above is
     * also asked of lists this test supplies: what is guarded here is the shipped state, and what is guarded there is the rule.
     *
     * @return list<string>
     */
    private function theConfiguredList(): array
    {
        $key = str_replace('gcc.', '', ThreeDecimalGateways::SETTING);
        $gcc = require $this->pathOf('config/gcc.php');

        $value = $gcc;
        foreach (explode('.', $key) as $segment) {
            $this->assertIsArray($value, ThreeDecimalGateways::SETTING . ' is not where it was in config/gcc.php');
            $this->assertArrayHasKey($segment, $value, ThreeDecimalGateways::SETTING . ' is not where it was in config/gcc.php');
            $value = $value[$segment];
        }

        $this->assertIsArray($value, ThreeDecimalGateways::SETTING . ' is no longer a list of gateways');

        return array_values(array_map('strval', $value));
    }

    /**
     * Every PHP file of the gateway money surface, as a repository-relative path, so a new gateway's file is scanned without being listed.
     *
     * @return list<string>
     */
    private function filesOfTheMoneySurface(): array
    {
        $files = [];
        foreach (self::MONEY_SURFACE as $root) {
            foreach ((array) glob($this->pathOf($root . '/*.php')) as $path) {
                $files[] = $root . '/' . basename((string) $path);
            }
            foreach ((array) glob($this->pathOf($root . '/*/*.php')) as $path) {
                $files[] = $root . '/' . basename(dirname((string) $path)) . '/' . basename((string) $path);
            }
        }
        sort($files);

        return array_values(array_unique($files));
    }

    /**
     * Whether a line is a comment, so a hundred WRITTEN ABOUT is not counted as a hundred being used -- the money class explains its own
     * rounding with `(int) (1.15 * 100)` in a docblock, and a census that counted that would be measuring prose.
     */
    private function isAComment(string $line): bool
    {
        $trimmed = ltrim($line);

        return $trimmed !== '' && (
            str_starts_with($trimmed, '//')
            || str_starts_with($trimmed, '*')
            || str_starts_with($trimmed, '/*')
            || str_starts_with($trimmed, '#')
        );
    }

    /** @return array<int, string> line number (from one) => the line */
    private function linesOf(string $file): array
    {
        $lines = file($this->pathOf($file), FILE_IGNORE_NEW_LINES);

        $this->assertIsArray($lines, "$file could not be read");

        return array_combine(range(1, count($lines)), $lines);
    }

    /** The repository root, read from this file's own place, because these tests run without a Laravel application. */
    private function pathOf(string $relative): string
    {
        return dirname(__DIR__, 3) . '/' . $relative;
    }
}
