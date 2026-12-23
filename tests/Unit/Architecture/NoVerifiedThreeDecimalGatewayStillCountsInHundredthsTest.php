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
 * what the code DOES -- {@see \Tests\Feature\Payments\AGatewayIsToldTheAmountInItsCurrencysMinorUnitTest} and
 * {@see \Tests\Feature\MyFatoorah\TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest} are what do that, for the first two gateways that
 * were moved.
 *
 * **"THE SHARED ARITHMETIC" IS NOT ONE SWITCH FOR EVERY GATEWAY, and that is why the question is asked per gateway.** A gateway sent a
 * COUNT OF COINS reads {@see \App\Services\Payments\CurrencyMinorUnit}, and so does one that is sent the same count written as a DECIMAL
 * (PayTabs, PayPal and Flutterwave); MyFatoorah is sent a decimal too and reads {@see \App\Services\MyFatoorah\Money}, which has its own
 * switch over the same `StorefrontCurrency::decimalsOf()` authority. Asking the count-of-coins switch about MyFatoorah would answer for code
 * it does not run, and would make approving one gateway's scale cost an approval of another's.
 *
 * **THE SCOPE IS STATED BECAUSE A CENSUS OF ONE DIRECTORY IS NOT A CENSUS OF THE PLATFORM'S GATEWAY MONEY.** An earlier version of this test
 * scanned `app/Http/Controllers/Payment_Methods` alone and reported four gateways at seven sites. Widening it to the whole gateway money
 * surface found two more sites that the controller directory does not hold: a SECOND Paystack controller in `app/Packages`, and the
 * acceptance comparison of MyFatoorah -- a different failure from an undercharge, which is why it is named rather than counted. Both have
 * since left this list by different doors: MyFatoorah's arithmetic moved behind its own switch, and the duplicate controller was deleted.
 * The first Paystack controller, Bkash, RazorPay and Stripe left it when their confirmations were moved onto
 * {@see \App\Services\Payments\ConcludesAGatewayReturn}.
 * **None remains**, and the surface is still scanned whole, because what made the narrow census wrong was its
 * scope and not its arithmetic.
 *
 * **Stripe is the measured reason the list is a list and not a rule.** Its three-decimal currencies must be sent in the smallest unit
 * ROUNDED TO A MULTIPLE OF TEN, so even multiplying by a thousand would be wrong there. RazorPay asks for the same. Neither holds a hundred
 * any more, and neither is a gateway this test lets into the list. Bkash takes taka alone, which has two places. None of those is a fact a
 * repository may infer, which is why nothing here CHANGES an arithmetic: it refuses to let the list be opened for a gateway whose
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
     * RazorPay and Stripe read it too and are NOT here: their documentation asks for the last digit of a three-decimal amount to be a zero, and
     * nothing rounds one to that yet, so a basket of 10.234 KWD would be asked for in a figure neither of them takes.
     *
     * @var array<string, string> gateway key => the controller file that must read it
     */
    private const COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT = [
        'bkash' => 'app/Http/Controllers/Payment_Methods/BkashPaymentController.php',
        'paymob_accept' => 'app/Http/Controllers/Payment_Methods/PaymobController.php',
        'paystack' => 'app/Http/Controllers/Payment_Methods/PaystackController.php',
    ];

    /**
     * The gateways that are handed a DECIMAL, and read the shared arithmetic for it all the same.
     *
     * A separate const, because the PROOF is different: such a gateway multiplies nothing, so the census below finds no hundred in it whether
     * it was moved or not, and what it held before was a `round($amount, 2)` or the stored text. What is asserted of it is that the figure it
     * is asked for is the count of coins written in whole units, that the figure it answers with goes back into coins by the same class, and
     * that it rounds nothing of its own.
     *
     * Being here says that our code counts right, and nothing about the provider. Of the three, `App\Traits\PaymentGatewayTrait` lists a
     * three-decimal currency for PayTabs alone.
     *
     * @var array<string, string> gateway key => the controller file that must read it
     */
    private const COUNTS_IN_ITS_CURRENCYS_OWN_COIN_AND_IS_HANDED_A_DECIMAL = [
        'flutterwave' => 'app/Http/Controllers/Payment_Methods/FlutterwaveV3Controller.php',
        'paypal' => 'app/Http/Controllers/Payment_Methods/PaypalPaymentController.php',
        'paytabs' => 'app/Http/Controllers/Payment_Methods/PaytabsController.php',
    ];

    /**
     * The hardcoded hundreds that are still there, measured file by file and line by line on 2026-12-04. None is, since Stripe's two left.
     *
     * A line number is recorded so a move is noticed rather than tolerated, and the whole set is asserted so a gateway that grows one is
     * named instead of slipping in behind the others.
     *
     * @var array<string, array<string, list<int>>> gateway key => file => lines
     */
    private const STILL_COUNTS_IN_HUNDREDTHS = [
        // `paystack` WAS HERE with two controllers. The routed one reads the shared arithmetic now. The other, in `app/Packages/PaystackGateway`,
        // was a defective copy of it and was DELETED on 2026-12-04 rather than recorded:
        // `test_the_deleted_second_paystack_controller_has_not_come_back` says why and is the tripwire.
        // `stripe` WAS HERE too. Its session and its return both count in the shared arithmetic now, and the last digit it asks to be a zero is why it
        // is still refused by the list below.
        // `fatoorah` WAS HERE until 2026-12-04, at `app/Services/MyFatoorah/Money.php:49`, and it was never an outbound amount: MyFatoorah is
        // handed a DECIMAL amount, so no undercharge of a tenth was ever possible on that path. What counted in hundredths was the INVOICE
        // AMOUNT and the ACCEPTANCE COMPARISON -- a basket of 10.234 KWD invoiced as 10.230, and both sides of the check converted to whole
        // halalas, which for a three-decimal currency is a tolerance of five fils either way. Both now read the currency's own places behind
        // `Money::SWITCH`, which is what moved it out of this list and into the one below.
    ];

    /**
     * The gateway whose amounts are DECIMAL, so the shared count-of-coins arithmetic never touches them, and which reached the currency's
     * own places through its own class and its own switch instead.
     *
     * A separate const rather than a row of the one above, because the PROOF is different: there is no `CurrencyMinorUnit::` to count in a
     * file that is never handed a count of coins. What is asserted of it is that it names its own switch, that it asks
     * `StorefrontCurrency::decimalsOf()` for the places, and that every hundred it still holds is reached only on the two-place branch --
     * which is why the census above no longer sees one.
     *
     * @var array<string, string> gateway key => the class that answers for its scale
     */
    private const COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT_THROUGH_ITS_OWN_CLASS = [
        'fatoorah' => 'app/Services/MyFatoorah/Money.php',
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
            . 'price or accepting a payment to the nearest ten fils. Move its amount AND the check that reads it back to the currency\'s '
            . 'own places first -- CurrencyMinorUnit::of() for a gateway sent a count of coins, and its own class for one sent a decimal.',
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
            'the first gateway whose arithmetic was moved' => [['paymob_accept'], []],
            'Stripe, whose own three-decimal rule is not even a thousand' => [['stripe'], ['stripe']],
            'Bkash, which reads the shared arithmetic and starts a payment in taka alone' => [['bkash'], []],
            'RazorPay, whose three-decimal amounts have to end in a zero' => [['razor_pay'], ['razor_pay']],
            'Paystack, whose one remaining controller reads the shared arithmetic' => [['paystack'], []],
            'PayTabs, which is handed a decimal and listed with three such currencies' => [['paytabs'], []],
            'the other two that are handed a decimal' => [['paypal', 'flutterwave'], []],
            // Not refused here any more, and this is the only entry that changed on 2026-12-04. What this rule asks is whether a gateway's
            // arithmetic was ever moved; MyFatoorah's was. What it does NOT say is that a dinar payment would now go through: at runtime
            // `ThreeDecimalGateways` also asks whether that arithmetic is counting in the currency's own places right now, which for this
            // gateway means `Money::SWITCH`, and it ships off.
            'MyFatoorah, whose own class and own switch reached the fils' => [['fatoorah'], []],
            'the moved one beside two that were not' => [['paymob_accept', 'stripe', 'razor_pay'], ['razor_pay', 'stripe']],
            'a gateway with no arithmetic recorded either way' => [['foloosi'], ['foloosi']],
        ];
    }

    public function test_the_moved_gateway_reads_the_shared_arithmetic_on_both_halves(): void
    {
        foreach (self::COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT as $gateway => $file) {
            $source = file_get_contents($this->pathOf($file));

            $this->assertIsString($source, $file);
            $reads = preg_match_all('/CurrencyMinorUnit::/', $source);
            // A gateway that hands its answer over is compared for, and App\Services\Payments\GatewayConfirmations compares in the same arithmetic.
            $isComparedFor = str_contains($source, 'app(ConcludesAGatewayReturn::class)->pageFor(');

            $this->assertGreaterThanOrEqual(
                $isComparedFor ? 1 : 2,
                $reads,
                "$gateway does not read CurrencyMinorUnit on both halves in $file: the outbound amount and the confirmation comparison are one "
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
     * A gateway handed a decimal is asked for one figure and checked at the same one.
     *
     * Read as text, like the rest of this file. That a basket of 10.234 KWD is asked for as 10.234 and that an answer of 10.23 does not settle
     * it is run in `Tests\Feature\Payments\PaytabsSettlesItsOwnPaymentTest`, in both states of the switch.
     */
    public function test_a_gateway_that_is_handed_a_decimal_is_asked_and_checked_in_the_shared_arithmetic(): void
    {
        $this->assertStringContainsString(
            'minorUnits: CurrencyMinorUnit::of(',
            (string) file_get_contents($this->pathOf('app/Services/Payments/GatewayAnswer.php')),
            'GatewayAnswer::paidInWholeUnits() is how these gateways turn what they were answered into coins, and it no longer asks CurrencyMinorUnit.',
        );

        foreach (self::COUNTS_IN_ITS_CURRENCYS_OWN_COIN_AND_IS_HANDED_A_DECIMAL as $gateway => $file) {
            $source = (string) file_get_contents($this->pathOf($file));

            $this->assertStringContainsString(
                'CurrencyMinorUnit::inWholeUnits(',
                $source,
                "$gateway is recorded as moved, and $file does not take the figure it asks for from CurrencyMinorUnit::inWholeUnits().",
            );
            foreach (['->paidInWholeUnits(', 'app(ConcludesAGatewayReturn::class)->pageFor('] as $half) {
                $this->assertStringContainsString(
                    $half,
                    $source,
                    "$gateway is recorded as moved, and $file does not hand on what the gateway says it took ($half), so nothing compares it with "
                    . 'the figure it was asked for.',
                );
            }
            $this->assertSame(
                0,
                preg_match('/\bround\s*\(/', $source),
                "$gateway is recorded as moved and $file rounds an amount itself, to a number of places nobody asked the currency for.",
            );
        }
    }

    /**
     * The gateway with its own money class asks the currency how many places it has, and the hundred it kept is on the two-place branch.
     *
     * This is the half of the proof that is about TEXT and nothing else -- these tests boot no application, so nothing here can run
     * `Money::places()` and watch it answer. What a runtime answers, in both switch states and on both halves of the path, is
     * `Tests\Feature\MyFatoorah\TheMyFatoorahAmountFollowsTheCurrencysOwnCoinTest`. What is held here is the thing a runtime check
     * cannot hold: that the file has not quietly gone back to counting every currency in hundredths, which is exactly how it would stop
     * being visible to the census above.
     */
    public function test_the_gateway_with_its_own_money_class_asks_the_currency_for_its_places(): void
    {
        foreach (self::COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT_THROUGH_ITS_OWN_CLASS as $gateway => $file) {
            $source = (string) file_get_contents($this->pathOf($file));

            $this->assertStringContainsString(
                "'gcc.payments.myfatoorah_amounts_in_the_currencys_minor_unit'",
                $source,
                "$gateway is recorded as moved, and $file names no switch of its own. A scale that cannot be turned off is not what was "
                . 'approved: the owner reserved the decision, so the class has to read a row.',
            );
            $this->assertStringContainsString(
                'decimalsOf(',
                $source,
                "$gateway is recorded as moved and $file does not ask StorefrontCurrency how many places the currency has, so whatever "
                . 'scale it is using, it is not the currency\'s.',
            );

            $guards = preg_match_all('/\$places === self::TWO_PLACES/', $source);

            $this->assertGreaterThanOrEqual(
                2,
                $guards,
                "$file reaches a two-place branch fewer than twice. The hundred it keeps for the riyal is only safe while every use of it "
                . 'is behind that test, and the census above cannot see a hundred written as a named constant.',
            );
        }

        foreach (['PaymentVerificationService.php', 'PaymentInitiationService.php'] as $service) {
            $this->assertStringContainsString(
                'Money::',
                (string) file_get_contents($this->pathOf('app/Services/MyFatoorah/' . $service)),
                "$service no longer decides anything with that money class, so this census entry needs re-reading.",
            );
        }
    }

    /**
     * The deleted second Paystack controller has not come back.
     *
     * `app/Packages/PaystackGateway/NewPaystackController.php` was a duplicate of the routed Paystack controller, unrouted for as long as
     * it existed, and it was deleted on 2026-12-04. Deleting it rather than recording its hundred was the right way round because its one
     * substantive difference from the file that stays was a DEFECT, not an improvement: it read `$data['currency']` where the routed
     * controller reads `$data['currency_code']`, which is the column `payment_requests` actually has, so every payment through it would
     * have fallen through to the `'XOF'` default. XOF has no minor unit at all, so the hundred it multiplied by was a 100x OVERCHARGE and
     * not the undercharge of a tenth the rest of this census is about. Anybody restoring it as "the new one" would be restoring that.
     *
     * Both halves are asserted, because they fail differently: the file coming back is a duplicate returning with its own defect, and a
     * route naming the class while the file is gone is a fatal error on a payment callback.
     */
    public function test_the_deleted_second_paystack_controller_has_not_come_back(): void
    {
        $this->assertFileDoesNotExist(
            $this->pathOf('app/Packages/PaystackGateway/NewPaystackController.php'),
            'The duplicate Paystack controller is back. It defaults every payment to XOF, which has no minor unit, and multiplies by a '
            . 'hardcoded hundred, so it charges a hundred times the basket. Use '
            . 'App\Http\Controllers\Payment_Methods\PaystackController, which reads currency_code.',
        );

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
            'A route names App\Packages\PaystackGateway\NewPaystackController, which was deleted on 2026-12-04. Point the route at '
            . 'App\Http\Controllers\Payment_Methods\PaystackController instead.',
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
            if (
                !array_key_exists($key, self::COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT)
                && !array_key_exists($key, self::COUNTS_IN_ITS_CURRENCYS_OWN_COIN_AND_IS_HANDED_A_DECIMAL)
                && !array_key_exists($key, self::COUNTS_IN_ITS_CURRENCYS_MINOR_UNIT_THROUGH_ITS_OWN_CLASS)
            ) {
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
