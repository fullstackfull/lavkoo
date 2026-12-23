<?php

namespace Tests\Unit\Wallet;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * What a customer has to spend is asked of `App\Services\Wallet\MarketBalanceReader`, which knows whose country a balance is in (E-01, E-04). The two
 * columns of the customer's row add every country up, dinars and riyals alike, so a screen or a refusal that reads one of them by hand is wrong for a
 * customer of any country that keeps its own balances, and right for everybody until the day it is switched on.
 */
final class ABalanceIsReadThroughItsReaderTest extends TestCase
{
    private const ROOTS = ['app', 'Modules', 'resources/views', 'resources/themes'];

    /** Who may touch the column itself, and why. */
    private const MAY = [
        'app/Services/Customer/CustomerPointsWriter.php' => 'the writer of the column, under the lock of the row',
        'app/Services/Customer/CustomerWalletWriter.php' => 'the writer of the column, under the lock of the row',
    ];

    private const A_READING = '/(?:\?->|->)(?:wallet_balance|loyalty_point)\b(?!\s*\()|\[\s*[\'"](?:wallet_balance|loyalty_point)[\'"]\s*\]/';

    public function test_no_screen_and_no_refusal_reads_a_balance_off_the_customers_row(): void
    {
        $found = [];
        foreach (self::ROOTS as $root) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::path($root), FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() === 'php' && preg_match(self::A_READING, self::codeOf($file->getPathname())) === 1) {
                    $found[] = substr($file->getPathname(), strlen(self::path('')));
                }
            }
        }
        sort($found);

        $this->assertSame(array_keys(self::MAY), $found, 'Ask MarketBalanceReader: wallet()/points() for the storefront being served, forTheOrder() for the country an order was sold in, ofEachMarket() for a screen that serves none.');
    }

    public function test_the_check_sees_every_way_a_balance_is_read(): void
    {
        foreach (['$user->wallet_balance', "auth('customer')->user()?->wallet_balance ?? 0", "\$customer['loyalty_point']", '$user->loyalty_point < 5'] as $reading) {
            $this->assertSame(1, preg_match(self::A_READING, $reading), $reading);
        }
        foreach (["->where('loyalty_point', '<', 0)", '$account->points', "['wallet_balance' => \$balances->wallet(\$user)]", '$this->wallet_balance_of($customer)'] as $other) {
            $this->assertSame(0, preg_match(self::A_READING, $other), $other);
        }
    }

    private static function codeOf(string $file): string
    {
        $source = (string) file_get_contents($file);
        if (str_ends_with($file, '.blade.php')) {
            return (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
        }

        return implode('', array_map(
            static fn (array|string $token): string => is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]),
            token_get_all($source),
        ));
    }

    private static function path(string $inTheTree): string
    {
        return dirname(__DIR__, 3) . '/' . $inTheTree;
    }
}
