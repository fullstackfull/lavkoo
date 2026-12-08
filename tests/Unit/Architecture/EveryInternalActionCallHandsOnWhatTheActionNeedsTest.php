<?php

namespace Tests\Unit\Architecture;

use Tests\TestCase;

/**
 * A controller method that calls a public method of its own class passes every argument that method requires.
 *
 * The container fills a controller method's parameters from its type hints. It does not fill the arguments of a call, so the moment an
 * action is called from PHP -- which is what every bulk screen of this panel does, delegating per id rather than reimplementing a handler
 * -- the caller owes the callee every service it declares. Nothing held that, and PHP cannot: these call sites are in methods the
 * container never looks at, so a service added to the callee's signature becomes an `ArgumentCountError` raised at the first id of the
 * first batch, in production, on a screen no test drove.
 *
 * That is not hypothetical. `Admin\Order\OrderController::updateStatus()` took a fifth collaborator (`RefundClaims`, commit efdae1cc,
 * E-13) and its bulk delegator kept calling it with four, so `admin/orders/bulk-status` answered 500 to every batch an operator sent, in
 * every status, from the day that landed until a test drove the route
 * ({@see \Tests\Feature\Storefront\StorefrontStopNotificationsTest::test_the_administrator_moves_orders_of_two_markets_in_one_bulk_request_and_each_customer_is_told_of_their_own}).
 *
 * This is the census that refuses the next one, and it refuses it at the signature rather than at the request: it reads the application's
 * own text for every call a controller makes to a public method of itself and compares the arguments handed over with what that method
 * requires. Reflection is deliberately not used -- loading every controller class fatals on the ones whose Laravel UI traits this
 * application no longer ships -- so both sides are read from the text by the tokeniser. A pattern would not do: these calls are written
 * over several lines with trailing commas, and commas counted in text are the ones inside nested calls and arrays too.
 *
 * The bulk screens are pinned by name as well, so one added or removed is read by a person rather than silently covered or silently lost.
 */
final class EveryInternalActionCallHandsOnWhatTheActionNeedsTest extends TestCase
{
    /**
     * Every bulk screen that delegates to a single-item handler, and how many arguments it hands over: `Class::caller -> callee` =>
     * [arguments passed, arguments required].
     *
     * Three of the four call a handler that needs nothing but the request, which is why their figures are 1 and 1. They are in the census
     * because the day one of those handlers takes a service, this is what names them.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    private const EVERY_BULK_SCREEN_AND_WHAT_IT_HANDS_ON = [
        'Admin/Customer/CustomerController.php::bulkUpdateStatus -> updateStatus' => [1, 1],
        'Admin/Order/OrderController.php::bulkUpdateStatus -> updateStatus' => [4, 4],
        'Admin/Product/ProductController.php::bulkUpdateStatus -> updateFeaturedStatus' => [1, 1],
        'Admin/Product/ProductController.php::bulkUpdateStatus -> updateStatus' => [1, 1],
        'Admin/Vendor/VendorController.php::bulkUpdateStatus -> updateStatus' => [1, 1],
    ];

    public function test_no_controller_calls_a_method_of_itself_with_too_few_arguments(): void
    {
        $tooFew = [];

        foreach ($this->everyCallAControllerMakesToItself() as $call => [$passed, $required]) {
            if ($passed < $required) {
                $tooFew[$call] = "{$passed} passed, {$required} required";
            }
        }

        $this->assertSame([], $tooFew, 'the container fills a route\'s parameters, not a call\'s arguments: these calls raise ArgumentCountError the first time the screen is used');
    }

    public function test_the_bulk_screens_that_delegate_to_a_single_item_handler_are_the_measured_ones(): void
    {
        $bulk = array_filter(
            $this->everyCallAControllerMakesToItself(),
            static fn (array $counts, string $call): bool => str_contains($call, '::bulk'),
            ARRAY_FILTER_USE_BOTH,
        );

        $this->assertSame(self::EVERY_BULK_SCREEN_AND_WHAT_IT_HANDS_ON, $bulk, 'a bulk screen now delegates somewhere new, or no longer delegates: read what it hands over');
    }

    /**
     * Reads the application's own text: every `$this->method(...)` call a controller makes to a public method it declares itself, with the
     * arguments counted at the call site and the requirement counted at the declaration.
     *
     * A call that spreads an array (`...$arguments`) is left out: how many arguments it carries is not in the text.
     *
     * @return array<string, array{0: int, 1: int}> `file::caller -> callee` => [arguments passed, arguments required]
     */
    private function everyCallAControllerMakesToItself(): array
    {
        $calls = [];

        foreach ($this->everyController() as $file => $source) {
            $tokens = token_get_all($source);
            $required = $this->whatEachPublicMethodRequires($tokens);
            $caller = '';

            foreach ($tokens as $position => $token) {
                if (is_array($token) && $token[0] === T_FUNCTION) {
                    $caller = $this->stringAfter($tokens, $position) ?? $caller;

                    continue;
                }

                $callee = $this->calleeOfTheCallAt($tokens, $position);

                if ($callee === null || !isset($required[$callee[0]]) || $callee[0] === $caller) {
                    continue;
                }

                [$name, $opening] = $callee;
                $passed = $this->argumentsFrom($tokens, $opening);

                if ($passed !== null) {
                    $calls["{$file}::{$caller} -> {$name}"] = [$passed, $required[$name]];
                }
            }
        }

        ksort($calls);

        return $calls;
    }

    /** @return array<string, string> the controllers of the application: path under Http/Controllers => its own text */
    private function everyController(): array
    {
        $controllers = [];
        $directory = app_path('Http/Controllers');

        /** @var \SplFileInfo $entry */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $entry) {
            if ($entry->isFile() && $entry->getExtension() === 'php') {
                $controllers[str_replace($directory . '/', '', $entry->getPathname())] = file_get_contents($entry->getPathname());
            }
        }

        ksort($controllers);

        return $controllers;
    }

    /**
     * What each public method declared in this text requires: a parameter with a default value, or a variadic one, is not required.
     *
     * @return array<string, int> method => arguments required
     */
    private function whatEachPublicMethodRequires(array $tokens): array
    {
        $required = [];

        foreach ($tokens as $position => $token) {
            if (!is_array($token) || $token[0] !== T_FUNCTION || $this->visibilityBefore($tokens, $position) !== 'public') {
                continue;
            }

            $name = $this->stringAfter($tokens, $position);
            $opening = $name === null ? null : $this->next($tokens, (int) $this->next($tokens, $position));

            if ($name === null || $name === '__construct' || $opening === null || $tokens[$opening] !== '(') {
                continue;
            }

            $required[$name] = $this->requiredParametersFrom($tokens, $opening);
        }

        return $required;
    }

    /** How many of the parameters declared in the bracket at this position have to be given a value by the caller. */
    private function requiredParametersFrom(array $tokens, int $opening): int
    {
        $required = 0;

        foreach ($this->topLevelPartsFrom($tokens, $opening) as $parameter) {
            $optional = false;

            foreach ($parameter as $token) {
                if ($token === '=' || (is_array($token) && $token[0] === T_ELLIPSIS)) {
                    $optional = true;
                }
            }

            if (!$optional) {
                $required++;
            }
        }

        return $required;
    }

    /** The arguments of the call whose bracket is at this position, or null when the call spreads an array and the count is not in the text. */
    private function argumentsFrom(array $tokens, int $opening): ?int
    {
        $arguments = $this->topLevelPartsFrom($tokens, $opening);

        foreach ($arguments as $argument) {
            foreach ($argument as $token) {
                if (is_array($token) && $token[0] === T_ELLIPSIS) {
                    return null;
                }
            }
        }

        return count($arguments);
    }

    /**
     * The comma-separated parts inside the bracket at this position, each as its own list of tokens, whitespace and comments dropped. An
     * empty bracket, and a bracket holding nothing but a trailing comma, are no parts at all.
     *
     * @return list<list<array{0: int, 1: string}|string>>
     */
    private function topLevelPartsFrom(array $tokens, int $opening): array
    {
        $parts = [];
        $part = [];
        $depth = 0;

        for ($position = $opening, $last = count($tokens); $position < $last; $position++) {
            $token = $tokens[$position];

            if (is_array($token)) {
                if (!in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $part[] = $token;
                }

                continue;
            }

            if (in_array($token, ['(', '[', '{'], true)) {
                if (++$depth > 1) {
                    $part[] = $token;
                }

                continue;
            }

            if (in_array($token, [')', ']', '}'], true)) {
                if (--$depth === 0) {
                    break;
                }

                $part[] = $token;

                continue;
            }

            if ($token === ',' && $depth === 1) {
                $parts[] = $part;
                $part = [];

                continue;
            }

            $part[] = $token;
        }

        if ($part !== []) {
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * The method called at this position and the bracket its arguments are in, when the position starts a `$this->method(` call.
     *
     * @return array{0: string, 1: int}|null
     */
    private function calleeOfTheCallAt(array $tokens, int $position): ?array
    {
        $token = $tokens[$position];

        if (!is_array($token) || $token[0] !== T_VARIABLE || $token[1] !== '$this') {
            return null;
        }

        $arrow = $this->next($tokens, $position);
        $name = $arrow === null ? null : $this->next($tokens, $arrow);
        $opening = $name === null ? null : $this->next($tokens, $name);

        if ($opening === null || !is_array($tokens[$arrow]) || $tokens[$arrow][0] !== T_OBJECT_OPERATOR) {
            return null;
        }

        if (!is_array($tokens[$name]) || $tokens[$name][0] !== T_STRING || $tokens[$opening] !== '(') {
            return null;
        }

        return [$tokens[$name][1], $opening];
    }

    /** The visibility a method was declared with, taken from the tokens before its `function`. */
    private function visibilityBefore(array $tokens, int $position): string
    {
        for ($back = $position - 1; $back >= 0; $back--) {
            $token = $tokens[$back];

            if (is_array($token) && in_array($token[0], [T_PUBLIC, T_PRIVATE, T_PROTECTED], true)) {
                return strtolower($token[1]);
            }

            if (is_array($token) && !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_STATIC, T_ABSTRACT, T_FINAL], true)) {
                break;
            }

            if (!is_array($token)) {
                break;
            }
        }

        return 'public';
    }

    private function next(array $tokens, int $position): ?int
    {
        for ($next = $position + 1, $last = count($tokens); $next < $last; $next++) {
            if (!is_array($tokens[$next]) || !in_array($tokens[$next][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $next;
            }
        }

        return null;
    }

    private function stringAfter(array $tokens, int $position): ?string
    {
        $next = $this->next($tokens, $position);

        return $next !== null && is_array($tokens[$next]) && $tokens[$next][0] === T_STRING ? $tokens[$next][1] : null;
    }
}
