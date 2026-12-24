<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * No gateway fills a missing currency with one of its own choosing, and no gateway settles a payment by its own hand (axis-d:811, D2-11).
 *
 * Both rules are about code that is not written yet. {@see \Tests\Feature\Payments\AGatewayIsNeverToldACurrencyThePaymentDoesNotNameTest} drives the four
 * gateways that once guessed; the next one to be added will be written by looking at a gateway that is here, and what it finds here it repeats.
 */
class NoGatewayGuessesACurrencyTest extends TestCase
{
    private const GATEWAYS = 'app/Http/Controllers/Payment_Methods';

    /**
     * The gateways that still write a payment as paid themselves, each inside checks of its own. Every other one hands the provider's answer to
     * App\Services\Payments\ConcludesAGatewayReturn, which compares the payment, its amount and its currency, and settles once.
     */
    private const SETTLES_BY_ITS_OWN_HAND = [
        'BkashPaymentController.php', 'LiqPayController.php', 'MercadoPagoController.php', 'MtnCashPaymentController.php', 'PaymeraController.php',
        'PaytmController.php', 'RazorPayController.php', 'SenangPayController.php', 'SslCommerzPaymentController.php', 'StripePaymentController.php',
    ];

    public function test_no_currency_is_written_where_a_payments_own_is_missing(): void
    {
        $guesses = [];
        foreach ($this->gateways() as $path => $source) {
            array_push($guesses, ...self::currenciesGuessedIn(path: $path, source: $source));
        }

        $this->assertSame([], $guesses, 'A payment is asked for in the currency it names, or not at all. Refuse a payment without one where the payment is read.');
    }

    /** The reader finds each way a currency has been guessed, and leaves alone a gateway that has one currency and says so. */
    public function test_the_reader_knows_a_guess_when_it_sees_one(): void
    {
        $guess = static fn (string $line): array => self::currenciesGuessedIn(path: 'a gateway', source: "<?php\n{$line}\n");

        $this->assertSame(["a gateway:2 falls back to 'usd'"], $guess("\$body = ['currency' => \$code ?? 'usd'];"));
        $this->assertSame(['a gateway:2 falls back to "USD"'], $guess('$currency = $payment->currency_code ?: "USD";'));
        $this->assertSame(["a gateway:2 falls back to 'NGN'"], $guess("\$currency = in_array(\$code, \$taken) ? \$code : 'NGN';"));
        $this->assertSame([], $guess("private const CURRENCY = 'MYR';"));
        $this->assertSame([], $guess("\$taken = ['NGN', 'GHS', 'USD' => 'US Dollar'];"));
        $this->assertSame([], $guess("\$mode = \$live ? 'live' : 'test';"));
        $this->assertSame([], $guess("\$verb = \$settled ? 'GET' : 'PUT';"));
    }

    public function test_a_payment_is_marked_paid_in_one_place_and_the_named_gateways(): void
    {
        $found = [];
        foreach ($this->gateways() as $path => $source) {
            if (preg_match('/[\'"]is_paid[\'"]\s*=>\s*(?:1|true)\b|->is_paid\s*=\s*(?:1|true)\b/', $source) === 1) {
                $found[] = basename($path);
            }
        }
        sort($found);

        $this->assertSame(self::SETTLES_BY_ITS_OWN_HAND, $found, 'A gateway settles through App\Services\Payments\ConcludesAGatewayReturn.');
    }

    /** @return list<string> every currency that stands after `??`, `?:` or the colon of a ternary */
    private static function currenciesGuessedIn(string $path, string $source): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        $guesses = [];
        $openTernaries = 0;
        foreach ($tokens as $index => $token) {
            if ($token->text === '?' && ($tokens[$index + 1]->text ?? '') !== ':') {
                $openTernaries++;
            }
            $before = $tokens[$index - 1] ?? null;
            $endsATernary = $before?->text === ':' && ($openTernaries > 0 || ($tokens[$index - 2]->text ?? '') === '?');
            if ($token->is(T_CONSTANT_ENCAPSED_STRING) && ($before?->is(T_COALESCE) || $endsATernary) && self::isACurrency(trim($token->text, '\'"'))) {
                $guesses[] = "{$path}:{$token->line} falls back to {$token->text}";
            }
            if ($token->text === ';') {
                $openTernaries = 0;
            }
        }

        return $guesses;
    }

    private static function isACurrency(string $word): bool
    {
        return in_array(strtoupper($word), self::currenciesOfEveryGateway(), true);
    }

    /** @return list<string> every currency any gateway of the platform is offered for, and the dinar and rial no gateway lists yet */
    private static function currenciesOfEveryGateway(): array
    {
        static $currencies = null;

        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/app/Traits/PaymentGatewayTrait.php');
        preg_match_all('/["\']([A-Z]{3})["\']\s*=>/', $source, $found);

        return $currencies ??= array_values(array_unique([...$found[1], 'KWD', 'BHD', 'OMR', 'QAR', 'AED', 'SAR']));
    }

    /** @return iterable<string, string> each gateway's controller and its source */
    private function gateways(): iterable
    {
        $root = dirname(__DIR__, 3);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . self::GATEWAYS, FilesystemIterator::SKIP_DOTS));
        $count = 0;
        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() === 'php') {
                $count++;
                yield substr($file->getPathname(), strlen($root) + 1) => (string) file_get_contents($file->getPathname());
            }
        }

        $this->assertGreaterThan(14, $count, 'the gateways are where this guard looks for them');
    }
}
