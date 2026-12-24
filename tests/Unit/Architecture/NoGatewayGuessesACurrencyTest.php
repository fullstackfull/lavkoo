<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * No gateway fills a missing currency with one of its own choosing, and no gateway settles a payment by its own hand (axis-d:811, D2-11).
 *
 * Both rules are about code that is not written yet: the next gateway to be added will be written by looking at a gateway that is here, and what it
 * finds here it repeats. What is read is text, so a guess written in a way {@see currenciesGuessedIn()} does not know passes here. What every start
 * address does with a payment that names no currency, or one its gateway does not take, is driven over the real routes in
 * {@see \Tests\Feature\Payments\AGatewayIsNeverToldACurrencyThePaymentDoesNotNameTest}.
 */
class NoGatewayGuessesACurrencyTest extends TestCase
{
    private const GATEWAYS = 'app/Http/Controllers/Payment_Methods';

    /** The rest of the road of a payment that exists: where it is written, where its currency is judged, and the gateway with services of its own. */
    private const WHERE_ELSE_A_PAYMENTS_CURRENCY_IS_HANDLED = [
        'app/Http/Middleware/EnsureGatewayTakesThisPayment.php',
        'app/Services/MyFatoorah',
        'app/Services/Storefront/GatewayCurrencyPolicy.php',
        'app/Traits/Payment.php',
    ];

    /**
     * The one place that does choose a currency, recorded and not repaired: before there is a payment, the resolver of the checkout answers with the
     * first active currency a gateway declares, and with the dollar where there is none. Whether it may is the shop's own setting, off as it ships
     * (`gateway_currency_refusal`, financial decision 9 in docs/gcc/DECISIONS.md), so a store that has not switched it on still has this.
     */
    private const THE_RECORDED_EXCEPTION = 'app/Traits/PaymentGatewayTrait.php';

    /** What stands where these files name a currency that is not a payment's: the currency an account with the provider settles in. */
    private const THE_ACCOUNTS_OWN = [
        'app/Services/MyFatoorah/GatewayAvailability.php looks a currency up with Currency::',
        "app/Services/MyFatoorah/GatewayConfigRepository.php is given 'SAR' by config()",
    ];

    /**
     * The gateway that still writes a payment as paid itself, inside checks of its own. Every other one hands the provider's answer to
     * App\Services\Payments\ConcludesAGatewayReturn or App\Services\Payments\SettlesAConfirmedPayment, which compares the payment, its amount and its
     * currency, and settles once.
     */
    private const SETTLES_BY_ITS_OWN_HAND = ['MtnCashPaymentController.php'];

    /** What may stand in for a payment's own currency: the same payment's, under its other name. */
    private const OF_THE_PAYMENT_ITSELF = '/^\$(?:payment|attempt)->\w*currency\w*$/';

    /** A value whose name ends in `currency` or `currency_code`, on its own or tidied. */
    private const IS_CALLED_A_CURRENCY = '/^(?:return|\(string\))*(?:(?:strto(?:upper|lower)|trim)\(.*currency\w*[\'"\])]*|[^(]*currency\w*[\'"\]]*)$/i';

    /** The same name on the left of what a value is given to. */
    private const IS_GIVEN_TO_A_CURRENCY = '/^[^=(]*currency\w*[\'"\]]*(?:=(?![=>])|=>)/i';

    /** The ways a line looks a currency up where a payment's own belongs. */
    private const LOOKS_A_CURRENCY_UP = ['Currency::', "'currencies'", '"currencies"', 'system_default_currency', 'getPaymentGatewayCurrencyCode'];

    /** The calls that read one field and take an answer for when it is not there. */
    private const READS_A_FIELD = [
        'array_get', 'config', 'data_get', 'env', 'get', 'getAttribute', 'getWebConfig', 'input', 'json', 'offsetGet', 'old', 'post', 'pull', 'query',
        'request', 'session', 'str', 'string', 'value', 'validated',
    ];

    /** What stands before the parenthesis of a call: its name, whole or with its namespace. */
    private const NAMES_A_CALL = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];

    public function test_no_currency_is_written_where_a_payments_own_is_missing(): void
    {
        $guesses = [];
        foreach ([...$this->gateways(), ...$this->theRestOfTheRoad()] as $path => $source) {
            array_push($guesses, ...self::currenciesGuessedIn(path: $path, source: $source));
        }
        $guesses = array_map(static fn (string $guess): string => (string) preg_replace('/:\d+ /', ' ', $guess), $guesses);

        $this->assertSame(
            self::THE_ACCOUNTS_OWN,
            $guesses,
            'A payment is asked for in the currency it names, or not at all. Refuse a payment without one where the payment is read.',
        );
    }

    /** The exception is one method, and what it does is what is written about it. One that is repaired leaves this test, and one that grows is seen. */
    public function test_the_resolver_of_the_checkout_is_the_one_recorded_exception(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/' . self::THE_RECORDED_EXCEPTION);
        $guesses = self::currenciesGuessedIn(path: 'line', source: $source);
        $resolver = substr_count(substr($source, 0, (int) strpos($source, 'function getPaymentGatewayCurrencyCode(')), "\n") + 1;

        $this->assertNotSame([], $guesses);
        foreach ($guesses as $guess) {
            $this->assertGreaterThanOrEqual($resolver, (int) substr($guess, strlen('line:')), "outside the resolver: {$guess}");
        }
        $this->assertSame("returns 'USD'", explode(' ', end($guesses), 2)[1], 'the last word of the resolver');
        $this->assertStringContainsString("'gateway_currency_refusal'", (string) file_get_contents(dirname(__DIR__, 3) . '/app/Services/Payments/GatewayCurrencySupport.php'));
    }

    /** @return iterable<string, array{string, list<string>}> a line of a gateway, and what the reader says of it */
    public static function lines(): iterable
    {
        yield 'a literal after ??' => ["\$body = ['currency' => \$code ?? 'usd'];", ["falls back to 'usd'"]];
        yield 'a literal after ?:' => ['$currency = $payment->currency_code ?: "USD";', ['falls back to "USD"']];
        yield 'the last arm of a ternary' => ["\$currency = in_array(\$code, \$taken) ? \$code : 'NGN';", ["falls back to 'NGN'"]];
        yield 'the first arm of a ternary' => ["\$currency = blank(\$code) ? 'USD' : \$code;", ["falls back to 'USD'", 'falls back to $code']];
        yield 'a tidied one' => ['$currency = strtoupper(trim((string) $data->currency_code)) ?: self::CURRENCY;', ['falls back to self::CURRENCY']];
        yield 'an assignment where it is missing' => ["if (blank(\$currency)) { \$currency = 'USD'; }", ["is set to 'USD'"]];
        yield 'a property set to one' => ["\$payment->currency_code = 'NGN';", ["is set to 'NGN'"]];
        yield 'a parameter that has one' => ["function ask(string \$currency = 'SAR') {}", ["is set to 'SAR'"]];
        yield '??=' => ["\$payment->currency_code ??= 'USD';", ["is set to 'USD'"]];
        yield '??= of anything' => ['$payment->currency_code ??= $first;', ['falls back to $first']];
        yield 'the default arm of a match' => ["\$sent = match (true) { \$known => \$code, default => 'USD' };", ["answers 'USD'"]];
        yield 'any arm of a match' => ["\$sent = match (\$country) { 'KW' => 'KWD', default => \$code };", ["answers 'KWD'"]];
        yield 'a field that is always the same' => ["\$body = ['currency' => 'BDT'];", ["answers 'BDT'"]];
        yield 'a return' => ["return 'USD';", ["returns 'USD'"]];
        yield 'a constant' => ['$currency = $payment->currency_code ?? LiqPay::CURRENCY_USD;', ['falls back to LiqPay::CURRENCY_USD']];
        yield 'a constant of its own' => ['$sent = $data->currency_code ?: self::CURRENCY;', ['falls back to self::CURRENCY']];
        yield 'a configured one' => ["\$c = \$data->currency_code ?? config('services.paytabs.currency');", ["falls back to config('services.paytabs.currency')"]];
        yield 'a configured one that ends in a literal' => [
            "\$c = \$data->currency_code ?? config('services.paytabs.currency', 'SAR');",
            ["falls back to config('services.paytabs.currency','SAR')", "is given 'SAR' by config()"],
        ];
        yield 'the one of the session' => ["\$c = \$data->currency_code ?? session('currency_code');", ["falls back to session('currency_code')", 'asks the session for a currency']];
        yield 'the one of the session, on its own' => ["\$currency = session('currency_code');", ['asks the session for a currency']];
        yield 'the one of the session, by its other name' => ["\$currency = Session::get('currency_code');", ['asks the session for a currency']];
        yield 'the first active one' => [
            "\$c = \$data->currency_code ?: Currency::where('status', 1)->first()?->code;",
            ["falls back to Currency::where('status',1)->first()?->code", 'looks a currency up with Currency::'],
        ];
        yield 'the first active one, from its table' => ["\$c = DB::table('currencies')->value('code');", ["looks a currency up with 'currencies'"]];
        yield 'the one of the store' => ["\$c = getWebConfig('system_default_currency');", ['looks a currency up with system_default_currency']];
        yield 'the one of the resolver' => ['$c = $this->getPaymentGatewayCurrencyCode($key);', ['looks a currency up with getPaymentGatewayCurrencyCode']];
        yield 'the last argument of a helper that reads a field' => ["\$c = data_get(\$payment, 'currency_code', 'SAR');", ["is given 'SAR' by data_get()"]];
        yield 'the same, of the array helper' => ["\$c = Arr::get(\$body, 'payment.currency', 'usd');", ["is given 'usd' by get()"]];
        yield 'the same, of a request' => ["\$c = \$request->input('currency', 'USD');", ["is given 'USD' by input()"]];
        yield 'the same, of a collection' => ["\$c = \$values->get(\"currency\", self::CURRENCY);", ['is given self::CURRENCY by get()']];
        yield 'the same, by its name' => ["\$c = data_get(target: \$payment, key: 'currency_code', default: 'SAR');", ["is given 'SAR' by data_get()"]];
        yield 'the same, by its name and first' => ["\$c = data_get(default: 'SAR', target: \$payment, key: 'currency_code');", ["is given 'SAR' by data_get()"]];
        yield 'the same, inside another call' => [
            "\$c = strtoupper((string) data_get(\$payment->toArray(), 'currency_code', \$this->first(\$rows)));",
            ['is given $this->first($rows) by data_get()'],
        ];
        yield 'a field that is filled in' => ["data_set(\$body, 'currency', 'SAR');", ["is given 'SAR' by data_set()"]];
        yield 'the one of the storefront' => [
            '$currency = strtoupper($currencyCode ?: $this->storefrontCurrency->currencyCodeInForce());',
            ['falls back to $this->storefrontCurrency->currencyCodeInForce()'],
        ];

        yield 'a gateway that has one currency and says so' => ["private const CURRENCY = 'MYR';", []];
        yield 'a currency a payment is compared with' => ["if (strtoupper(\$payment->currency_code) !== 'SYP') { return; }", []];
        yield 'the currencies a gateway takes' => ["\$taken = ['NGN', 'GHS', 'USD' => 'US Dollar'];", []];
        yield 'nothing where it is missing' => ["\$c = (string) (\$answer['currency'] ?? '');", []];
        yield 'null where it is missing' => ["\$c = \$answer['currency'] ?? null;", []];
        yield 'words that are no currency' => ["\$mode = \$live ? 'live' : 'test'; \$verb = \$settled ? 'GET' : 'PUT';", []];
        yield 'a fallback of something else' => ['$name = $payment->name ?? config("app.name");', []];
        yield 'a field that is read' => ["\$c = data_get(\$payment, 'currency_code');", []];
        yield 'a field that is read, or nothing' => ["\$c = data_get(\$payment, 'currency_code', '') . Arr::get(\$body, 'currency', null);", []];
        yield 'a field that is read, or the payment itself' => ["\$c = data_get(\$answer, 'currency', \$payment->currency_code);", []];
        yield 'another field that is read' => ["\$c = data_get(\$answer, 'method', 'card') . \$request->input('currency_name', 'none');", []];
        yield 'a row that is looked for' => ["\$rows = \$query->where('currency_code', 'SAR')->get();", []];
        yield 'the fields of a list' => ["\$fields = \$request->only(['currency_code', 'amount', 'SAR']);", []];
        yield 'a parameter named' => ['$this->ask(amount: $amount, currency: $payment->currency_code);', []];
    }

    /** @param list<string> $said */
    #[DataProvider('lines')]
    public function test_the_reader_knows_a_guess_when_it_sees_one(string $line, array $said): void
    {
        $this->assertSame(
            array_map(static fn (string $words): string => "a gateway:2 {$words}", $said),
            self::currenciesGuessedIn(path: 'a gateway', source: "<?php\n{$line}\n"),
        );
    }

    public function test_a_payment_is_marked_paid_in_one_place_and_the_one_named_gateway(): void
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

    /**
     * Every place a line of [source] puts a currency where a payment's own belongs: written out, taken from a constant, from the configuration, from the
     * session, or looked up.
     *
     * A line that carries two of them is named for both, so each entry says one thing.
     *
     * @return list<string>
     */
    private static function currenciesGuessedIn(string $path, string $source): array
    {
        $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));
        $matches = self::spansOf(tokens: $tokens, opener: 'match', open: '{', close: '}');
        $consts = self::spansOf(tokens: $tokens, opener: 'const', open: '=', close: ';');
        $guesses = [];
        $openTernaries = 0;
        foreach ($tokens as $index => $token) {
            if (self::opensATernary(tokens: $tokens, at: $index)) {
                $openTernaries++;
            }
            $isShort = ($tokens[$index - 1]->text ?? '') === '?';
            $endsATernary = $token->text === ':' && ($isShort || $openTernaries > 0) && !self::namesAnArgument(tokens: $tokens, at: $index);
            $openTernaries = in_array($token->text, [';', '{', '}'], true) ? 0 : $openTernaries - ($endsATernary && !$isShort ? 1 : 0);

            $said = array_filter([
                self::saidOfAFallback(tokens: $tokens, at: $index, isAFallback: $token->is([T_COALESCE, T_COALESCE_EQUAL]) || $endsATernary),
                in_array($index, $consts, true) ? null : self::saidOfALiteral(tokens: $tokens, at: $index, isInAMatch: in_array($index, $matches, true)),
                self::saidOfADefault(tokens: $tokens, at: $index),
                self::saidOfALookUp(tokens: $tokens, at: $index),
            ]);
            foreach ($said as $words) {
                $guesses[] = "{$path}:{$token->line} {$words}";
            }
        }

        return $guesses;
    }

    /**
     * What stands after `??`, `??=`, `?:` or the colon of a ternary: a currency written out, whatever it stands in for, or anything but nothing where what
     * is missing is a currency.
     *
     * @param list<PhpToken> $tokens
     */
    private static function saidOfAFallback(array $tokens, int $at, bool $isAFallback): ?string
    {
        if (!$isAFallback) {
            return null;
        }

        $fallback = self::textOf(tokens: $tokens, from: $at + 1);
        if (self::isACurrencyWrittenOut($tokens[$at + 1] ?? null)) {
            return ($tokens[$at]->is(T_COALESCE_EQUAL) ? 'is set to ' : 'falls back to ') . $tokens[$at + 1]->text;
        }

        return self::isAGuess($fallback) && self::isWhereACurrencyBelongs(tokens: $tokens, at: $at) ? "falls back to {$fallback}" : null;
    }

    /** Whether what stands in for a currency is anything but nothing, or the same payment's own. */
    private static function isAGuess(string $expression): bool
    {
        return !in_array(strtolower($expression), ["''", '""', 'null', ''], true) && preg_match(self::OF_THE_PAYMENT_ITSELF, $expression) !== 1;
    }

    /** @param list<PhpToken> $tokens whether what is missing is called a currency, or what it is given to is */
    private static function isWhereACurrencyBelongs(array $tokens, int $at): bool
    {
        $isShort = ($tokens[$at - 1]->text ?? '') === '?';
        $missing = self::textBefore(tokens: $tokens, at: $isShort ? $at - 1 : $at, endsAt: [',', ';', '{', '}', '=', '=>', '?']);
        $statement = self::textBefore(tokens: $tokens, at: $at, endsAt: [',', ';', '{', '}']);
        $isAComparison = preg_match('/[=!]=/', $missing) === 1;

        return !$isAComparison && (preg_match(self::IS_CALLED_A_CURRENCY, $missing) === 1 || preg_match(self::IS_GIVEN_TO_A_CURRENCY, $statement) === 1);
    }

    /** @param list<PhpToken> $tokens whether a `?` asks a question, and does not say that a type may be null */
    private static function opensATernary(array $tokens, int $at): bool
    {
        $before = $tokens[$at - 1] ?? null;
        $saysATypeMayBeNull = $before === null || in_array($before->text, ['(', ',', ':', '{', ';'], true)
            || $before->is([T_PUBLIC, T_PROTECTED, T_PRIVATE, T_READONLY, T_STATIC, T_VAR, T_CONST]);

        return $tokens[$at]->text === '?' && ($tokens[$at + 1]->text ?? '') !== ':' && !$saysATypeMayBeNull;
    }

    /** @param list<PhpToken> $tokens whether a colon follows the name of an argument */
    private static function namesAnArgument(array $tokens, int $at): bool
    {
        return ($tokens[$at]->text ?? '') === ':' && ($tokens[$at - 1] ?? null)?->is([T_STRING, T_DEFAULT])
            && in_array($tokens[$at - 2]->text ?? '', ['(', ','], true);
    }

    /** @param list<PhpToken> $tokens a currency written out where a value is given: assigned, returned, an arm of a match or a field */
    private static function saidOfALiteral(array $tokens, int $at, bool $isInAMatch): ?string
    {
        if (!self::isACurrencyWrittenOut($tokens[$at]) || $at === 0) {
            return null;
        }

        $literal = $tokens[$at]->text;
        $before = $tokens[$at - 1];

        return match (true) {
            $before->text === '=' => "is set to {$literal}",
            $before->text === '?' => "falls back to {$literal}",
            $before->is(T_RETURN) => "returns {$literal}",
            $before->is(T_DOUBLE_ARROW) && ($isInAMatch || stripos($tokens[$at - 2]->text ?? '', 'currency') !== false) => "answers {$literal}",
            default => null,
        };
    }

    /**
     * What a call is given in case it finds no currency: `data_get($payment, 'currency_code', 'SAR')`, in its place or by the name of the argument.
     *
     * A currency written out is one for any call that reads a field, and for one that names a currency beside it, unless rows are looked for by it. Any
     * other value is one only where a field is read, because another call may well take a currency and something that is none.
     *
     * @param list<PhpToken> $tokens
     */
    private static function saidOfADefault(array $tokens, int $at): ?string
    {
        $isNamed = ($tokens[$at - 2]->text ?? '') === 'default' && self::namesAnArgument(tokens: $tokens, at: $at - 1);
        $isInItsPlace = ($tokens[$at - 1]->text ?? '') === ',' && !self::namesAnArgument(tokens: $tokens, at: $at + 1);
        $opener = $isNamed || $isInItsPlace ? self::openerAround(tokens: $tokens, at: $at) : null;
        if ($opener === null) {
            return null;
        }

        $called = $tokens[$opener - 1]->text;
        $value = self::textOf(tokens: $tokens, from: $at);
        $readsAField = in_array($called, self::READS_A_FIELD, true);
        $isAskedForACurrency = self::namesACurrency(tokens: $tokens, opener: $opener, upTo: $isNamed ? count($tokens) : $at);
        $isAGuess = self::isACurrencyWrittenOut($tokens[$at])
            ? $readsAField || ($isAskedForACurrency && stripos($called, 'where') === false)
            : $readsAField && $isAskedForACurrency && self::isAGuess($value);

        return $isAGuess ? "is given {$value} by {$called}()" : null;
    }

    /** @param list<PhpToken> $tokens where the call opens that a value is directly an argument of, or null where it stands in a list or in no call */
    private static function openerAround(array $tokens, int $at): ?int
    {
        $depth = 0;
        for ($index = $at - 1; $index > 0; $index--) {
            $depth += in_array($tokens[$index]->text, [')', ']', '}'], true) ? 1 : (in_array($tokens[$index]->text, ['(', '[', '{'], true) ? -1 : 0);
            if ($depth < 0) {
                return $tokens[$index]->text === '(' && $tokens[$index - 1]->is(self::NAMES_A_CALL) ? $index : null;
            }
        }

        return null;
    }

    /** @param list<PhpToken> $tokens whether one of the arguments a call opens with, up to a token, is the name of a field that holds a currency */
    private static function namesACurrency(array $tokens, int $opener, int $upTo): bool
    {
        $depth = 0;
        for ($index = $opener + 1; $index < $upTo && $depth >= 0; $index++) {
            $token = $tokens[$index];
            $isAnArgument = $depth === 0 && in_array($tokens[$index - 1]->text, ['(', ',', ':'], true) && $token->is(T_CONSTANT_ENCAPSED_STRING);
            if ($isAnArgument && preg_match('/currency(_?code)?$/i', trim($token->text, '\'"')) === 1) {
                return true;
            }
            $depth += in_array($token->text, ['(', '[', '{'], true) ? 1 : (in_array($token->text, [')', ']', '}'], true) ? -1 : 0);
        }

        return false;
    }

    /** @param list<PhpToken> $tokens the currency of the session, or one read from the store's own list */
    private static function saidOfALookUp(array $tokens, int $at): ?string
    {
        $next = static fn (int $by): string => $tokens[$at + $by]->text ?? '';
        $names = strtolower($tokens[$at]->text) === 'session' ? implode('', array_map($next, range(1, 6))) : '';
        if (stripos($names, 'currency') !== false) {
            return 'asks the session for a currency';
        }

        $text = $tokens[$at]->text . ($next(1) === '::' && !in_array($next(2), ['class'], true) ? '::' : '');
        foreach (self::LOOKS_A_CURRENCY_UP as $way) {
            if ($text === $way || trim($text, '\'"') === $way) {
                return "looks a currency up with {$way}";
            }
        }

        return null;
    }

    /**
     * The expression that starts at a token, up to where it ends: written without its spaces.
     *
     * @param list<PhpToken> $tokens
     */
    private static function textOf(array $tokens, int $from): string
    {
        $text = '';
        $depth = 0;
        for ($index = $from; isset($tokens[$index]); $index++) {
            $token = $tokens[$index]->text;
            $depth += in_array($token, ['(', '[', '{'], true) ? 1 : (in_array($token, [')', ']', '}'], true) ? -1 : 0);
            if ($depth < 0 || ($depth === 0 && in_array($token, [',', ';', '?', ':', '??'], true))) {
                break;
            }
            $text .= $token;
        }

        return $text;
    }

    /**
     * What stands before a token, back to where it began.
     *
     * @param list<PhpToken> $tokens
     * @param list<string> $endsAt
     */
    private static function textBefore(array $tokens, int $at, array $endsAt): string
    {
        $text = '';
        $depth = 0;
        for ($index = $at - 1; $index >= 0; $index--) {
            $token = $tokens[$index]->text;
            $depth += in_array($token, [')', ']', '}'], true) ? 1 : (in_array($token, ['(', '[', '{'], true) ? -1 : 0);
            if ($depth < 0 || ($depth === 0 && in_array($token, $endsAt, true))) {
                break;
            }
            $text = $token . $text;
        }

        return $text;
    }

    /**
     * The places in a file that stand inside a construct: the arms of a match, or what a constant is.
     *
     * @param list<PhpToken> $tokens
     * @return list<int>
     */
    private static function spansOf(array $tokens, string $opener, string $open, string $close): array
    {
        $inside = [];
        foreach ($tokens as $index => $token) {
            if (strtolower($token->text) !== $opener) {
                continue;
            }
            $depth = 0;
            for ($at = $index; isset($tokens[$at]); $at++) {
                $depth += $tokens[$at]->text === $open ? 1 : 0;
                if ($tokens[$at]->text === $close && ($open === '=' || --$depth === 0)) {
                    break;
                }
                $inside[] = $at;
            }
        }

        return $inside;
    }

    private static function isACurrencyWrittenOut(?PhpToken $token): bool
    {
        return $token !== null && $token->is(T_CONSTANT_ENCAPSED_STRING) && self::isACurrency(trim($token->text, '\'"'));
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

    /** @return array<string, string> each gateway's controller and its source */
    private function gateways(): array
    {
        $gateways = $this->sourcesUnder(self::GATEWAYS);

        $this->assertGreaterThan(14, count($gateways), 'the gateways are where this guard looks for them');

        return $gateways;
    }

    /** @return array<string, string> */
    private function theRestOfTheRoad(): array
    {
        $sources = [];
        foreach (self::WHERE_ELSE_A_PAYMENTS_CURRENCY_IS_HANDLED as $place) {
            $found = $this->sourcesUnder($place);
            $this->assertNotSame([], $found, "{$place} is where this guard looks for it");
            $sources += $found;
        }

        return $sources;
    }

    /** @return array<string, string> the source of a file, or of every file under a directory, by its path */
    private function sourcesUnder(string $place): array
    {
        $root = dirname(__DIR__, 3);
        if (is_file("{$root}/{$place}")) {
            return [$place => (string) file_get_contents("{$root}/{$place}")];
        }

        $sources = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$place}", FilesystemIterator::SKIP_DOTS)) as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() === 'php') {
                $sources[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }
        ksort($sources);

        return $sources;
    }
}
