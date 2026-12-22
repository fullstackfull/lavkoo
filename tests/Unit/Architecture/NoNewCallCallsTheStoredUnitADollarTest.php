<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * New code does not call the unit amounts are stored in a dollar (financial decision 4's accepted successor; d:144).
 *
 * `Convert::usd()` and `Convert::usdPaymentModule()` are the old names of `Convert::toStoredUnits()` and `WhatAPaymentIsWorth::storedUnitsFor()`.
 * The stored unit is the store's own, so a reader who believes the old names reads riyals as dollars. The calls written before the new names
 * existed are listed below, file by file, with how many each has. The list is a ceiling and it only falls: a file that is not on it may not call
 * the old names, a file that is may not call them more often, and one that stops calling them needs nothing done here.
 */
class NoNewCallCallsTheStoredUnitADollarTest extends TestCase
{
    private const TREES = ['app', 'Modules', 'resources/views', 'resources/themes', 'routes'];

    private const A_CALL_BY_AN_OLD_NAME = '/\bConvert::(?:usd|usdPaymentModule)\s*\(/';

    /** @var array<string, int> file => the calls it had when the new names arrived */
    private const CALLS_WRITTEN_BEFORE_THE_NEW_NAMES = [
        'app/Http/Controllers/Customer/PaymentController.php' => 4,
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php' => 10,
        'app/Http/Controllers/RestAPI/v2/seller/shippingController.php' => 1,
        'app/Http/Controllers/RestAPI/v3/seller/CouponController.php' => 6,
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => 10,
        'app/Http/Controllers/RestAPI/v3/seller/shippingController.php' => 1,
        'app/Services/Catalog/TheVariantsASellerFormPosts.php' => 1,
        'app/Services/Customer/WalletPosting.php' => 1,
        'app/Utils/ProductManager.php' => 2,
    ];

    public function test_no_file_calls_the_old_names_more_often_than_it_did(): void
    {
        $more = [];

        foreach ($this->callsByAnOldName() as $file => $calls) {
            $ceiling = self::CALLS_WRITTEN_BEFORE_THE_NEW_NAMES[$file] ?? 0;

            if ($calls > $ceiling) {
                $more[] = "{$file}: {$calls} calls, {$ceiling} allowed";
            }
        }

        self::assertSame([], $more, 'These files call the stored unit a dollar. Convert::toStoredUnits() turns a typed figure into the unit amounts '
            . "are stored in, and WhatAPaymentIsWorth::storedUnitsFor() a payment:\n" . implode("\n", $more));
    }

    /** The reading above sees a call however it is spaced, and does not take a sentence about one for a call. */
    public function test_a_call_is_told_from_a_sentence_about_it(): void
    {
        self::assertSame(2, $this->callsIn("<?php\n\$price = Convert::usd(\$typed);\n\$bound = \\App\\Utils\\Convert::usdPaymentModule (\$typed, 'KWD');"));
        self::assertSame(0, $this->callsIn("<?php\n// Convert::usd(\$typed) is the old name.\n/** Convert::usdPaymentModule(\$typed) too. */\n\$price = Convert::toStoredUnits(\$typed);"));
        self::assertSame(1, $this->callsIn("{{-- Convert::usd(1) --}}\n<td>{{ \\App\\Utils\\Convert::usd(\$typed) }}</td>"));
    }

    /** @return array<string, int> */
    private function callsByAnOldName(): array
    {
        $root = dirname(__DIR__, 3);
        $found = [];

        foreach (self::TREES as $tree) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$tree}", FilesystemIterator::SKIP_DOTS)) as $file) {
                $calls = $file->getExtension() === 'php' ? $this->callsIn((string) file_get_contents($file->getPathname())) : 0;

                if ($calls > 0) {
                    $found[substr($file->getPathname(), strlen($root) + 1)] = $calls;
                }
            }
        }

        return $found;
    }

    private function callsIn(string $source): int
    {
        if (!str_contains($source, 'Convert::usd')) {
            return 0;
        }

        $withoutBladeComments = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
        $code = '';

        foreach (token_get_all($withoutBladeComments) as $token) {
            $code .= is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : (is_array($token) ? $token[1] : $token);
        }

        return (int) preg_match_all(self::A_CALL_BY_AN_OLD_NAME, $code);
    }
}
