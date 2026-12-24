<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * What share of an order's coupon a single order line carries is worked out in ONE place, and that place asks whether the
 * divisor is zero before it divides.
 *
 * The share is `(orders.discount_amount x the line's subtotal) / SUM over the order's lines of (qty x price + tax - discount)`.
 * Measured 2026-12-18, that arithmetic stood at **seven sites**, and only one of them asked the question:
 *
 * | site | what it asked before dividing |
 * | --- | --- |
 * | `app/Utils/OrderManager.php` `getRefundDetailsForSingleOrderDetails()` | `$totalProductPrice > 0 ? ... : 0` -- the only correct one |
 * | `app/Utils/OrderManager.php` `getRefundAmountFromOrderDetails()` | nothing; and it read `$orderDetails->discount_amount`, a column `order_details` has not got, and nothing in the three repositories called it |
 * | `app/Http/Controllers/RestAPI/v1/OrderController.php` `refund_request()` | nothing |
 * | `app/Http/Controllers/RestAPI/v1/OrderController.php` `refund_details()` | nothing |
 * | `app/Http/Controllers/RestAPI/v2/seller/RefundController.php` `refund_details()` | nothing |
 * | `app/Http/Controllers/Admin/Order/RefundController.php` `getDetailsView()` | `$order->discount_amount > 0` -- the NUMERATOR, which does not stop the division |
 * | `app/Http/Controllers/Vendor/RefundController.php` `getDetailsView()` | the same numerator guard |
 *
 * A divisor of zero is not an edge case the coupon rules rule out. `OrderManager::getTotalCouponAmount()` turns a coupon away
 * only when `min_purchase > eligible total`, so a coupon whose minimum is nought applies to a cart that totals nought and
 * writes `orders.discount_amount`. Every line of such an order then has a subtotal of zero and the order a product total of
 * zero, and each unguarded site raised `DivisionByZeroError`: HTTP 500 on `api/v1/customer/order/refund-details` and
 * `api/v1/customer/order/refund` (both measured before the change), on `api/v2/seller/refund/refund-details`, and on the two
 * panel screens.
 *
 * `RestAPI/v3/seller/RefundController::refund_details()` already took the figure from the one reader; the other five now do
 * the same, and the dead eighth copy is gone. {@see \Tests\Feature\Refund\ALinesShareOfTheCouponIsNotDividedByZeroTest} drives
 * the two customer endpoints, with a free line and with an ordinary one, so the share of a real coupon is pinned too.
 *
 * The reader walks PHP TOKENS and blanks every comment and string literal first, so the column's name in this file's own
 * prose, in a docblock or inside a query string is not a division. It reads its own eyes before it reads the tree
 * ({@see self::test_the_reader_finds_the_arithmetic_where_it_is_written()}): a census whose reader has gone blind reads green.
 */
class ALinesShareOfTheCouponIsWorkedOutInOnePlaceTest extends TestCase
{
    /** The column every copy of the arithmetic multiplies by. */
    private const THE_COLUMN = 'discount_amount';

    /** The one place that may divide by the order's product total, and the question it must keep asking. */
    private const THE_ONE_READER = 'app/Utils/OrderManager.php';
    private const THE_QUESTION = '$totalProductPrice > 0 ?';

    /**
     * Every screen and endpoint that reports a single line's share of the coupon. Each must take the figure from the one
     * reader rather than work it out again.
     */
    private const THE_SITES_THAT_REPORT_A_LINES_SHARE = [
        'app/Http/Controllers/Admin/Order/RefundController.php',
        'app/Http/Controllers/RestAPI/v1/OrderController.php',
        'app/Http/Controllers/RestAPI/v2/seller/RefundController.php',
        'app/Http/Controllers/RestAPI/v3/seller/RefundController.php',
        'app/Http/Controllers/Vendor/RefundController.php',
    ];

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /**
     * The lines of this source on which one statement both names the column and divides, with comments and string literals
     * blanked first.
     *
     * @return array<int, int>
     */
    private function divisionsThatNameTheColumn(string $source): array
    {
        $lines = [];
        $statement = '';
        $startLine = 0;
        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                [$id, $text, $line] = $token;
                if (in_array($id, [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                if (in_array($id, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                    $text = "''";
                }
                if ($startLine === 0 && $id !== T_WHITESPACE) {
                    $startLine = $line;
                }
                $statement .= $text;
                continue;
            }
            if ($token === ';' || $token === '{' || $token === '}') {
                if (str_contains($statement, self::THE_COLUMN) && str_contains($statement, '/')) {
                    $lines[] = $startLine;
                }
                $statement = '';
                $startLine = 0;
                continue;
            }
            $statement .= $token;
        }

        return $lines;
    }

    /** @return array<string, array<int, int>> every file of app/ and Modules/ that divides by something it calls the discount amount */
    private function sitesAcrossTheApplication(): array
    {
        $found = [];
        foreach (['app', 'Modules'] as $directory) {
            $walk = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->repositoryRoot() . '/' . $directory, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($walk as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $lines = $this->divisionsThatNameTheColumn((string) file_get_contents($file->getPathname()));
                if ($lines !== []) {
                    $found[str_replace($this->repositoryRoot() . '/', '', $file->getPathname())] = $lines;
                }
            }
        }
        ksort($found);

        return $found;
    }

    public function test_the_reader_finds_the_arithmetic_where_it_is_written(): void
    {
        $unguarded = <<<'PHP'
        <?php
        $subtotal = ($orderDetails->price * $orderDetails->qty) - $orderDetails->discount + $orderDetails->tax;
        $couponDiscount = ($order->discount_amount * $subtotal) / $totalProductPrice;
        PHP;

        $this->assertSame([3], $this->divisionsThatNameTheColumn($unguarded),
            'the reader no longer sees the very arithmetic this census exists to count');

        $inProseOnly = <<<'PHP'
        <?php
        // discount_amount / the order's product total was divided here once
        $note = 'discount_amount / total';
        $rate = $order->discount_amount;
        PHP;

        $this->assertSame([], $this->divisionsThatNameTheColumn($inProseOnly),
            'the reader counts the column named in a comment, a string or a plain read as a division');
    }

    public function test_a_lines_share_of_the_coupon_is_divided_in_one_place_only(): void
    {
        $sites = $this->sitesAcrossTheApplication();

        $this->assertSame([self::THE_ONE_READER], array_keys($sites),
            "a line's share of the order's coupon is divided outside the one reader that asks whether the divisor is zero. "
            . "Take the figure from OrderManager::getRefundDetailsForSingleOrderDetails() instead of working it out again:\n  - "
            . implode("\n  - ", array_map(
                static fn (string $file, array $lines): string => $file . ':' . implode(',', $lines),
                array_keys($sites),
                $sites,
            )));
        $this->assertCount(1, $sites[self::THE_ONE_READER],
            'the one reader divides more than once; only the share of the coupon belongs here');
    }

    public function test_the_one_place_asks_whether_the_divisor_is_zero(): void
    {
        $source = (string) file_get_contents($this->repositoryRoot() . '/' . self::THE_ONE_READER);

        $this->assertStringContainsString(self::THE_QUESTION, $source,
            'the one reader of a line\'s share of the coupon no longer asks whether the order\'s product total is zero');
        $this->assertStringNotContainsString('getRefundAmountFromOrderDetails', $source,
            'the dead copy of this arithmetic is back: it divided without the question and read a column order_details has not got');
    }

    public function test_every_screen_and_endpoint_that_reports_a_lines_share_takes_it_from_the_one_reader(): void
    {
        $silent = [];
        foreach (self::THE_SITES_THAT_REPORT_A_LINES_SHARE as $file) {
            $source = (string) file_get_contents($this->repositoryRoot() . '/' . $file);
            if (!str_contains($source, 'getRefundDetailsForSingleOrderDetails')) {
                $silent[] = $file;
            }
        }

        $this->assertSame([], $silent,
            "these report a line's share of the coupon without asking the one reader for it:\n  - " . implode("\n  - ", $silent));
    }
}
