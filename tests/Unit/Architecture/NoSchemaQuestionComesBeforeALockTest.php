<?php

namespace Tests\Unit\Architecture;

use App\Services\Marketplace\VendorLedger;
use App\Services\Payments\OneOrderPerPayment;
use App\Services\Payments\WhatAPaymentCovered;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;

/**
 * A transaction that waits for a row asks nothing about the schema before it waits.
 *
 * Under REPEATABLE READ the first plain read of a transaction fixes what all its later plain reads see. MySQL 8 keeps its catalogue in InnoDB, so
 * `Schema::hasTable()` is such a read; MariaDB does not, and SQLite has no such lock, so neither shows the fault. Where the question came first, the one who
 * had waited read the balance, the order or the stock as it was BEFORE the other one committed: a shop was paid twice, one payment built two orders, and
 * units came back or were placed twice.
 */
class NoSchemaQuestionComesBeforeALockTest extends TestCase
{
    private const QUESTION = '/\bSchema::has(?:Table|Column|Columns)\(|->isRecorded\(\)/';

    public function test_no_transaction_asks_about_the_schema_before_its_first_lock(): void
    {
        $asksFirst = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/app', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (array_slice(preg_split('/\bDB::(?:transaction\(|beginTransaction\(\))/', (string) file_get_contents($file->getPathname())), 1) as $transaction) {
                $ofThisMethod = preg_split('/\n    }\n/', $transaction)[0];
                $beforeTheLock = explode('lockForUpdate(', $ofThisMethod, 2);
                if (count($beforeTheLock) === 2 && preg_match(self::QUESTION, $beforeTheLock[0]) === 1) {
                    $asksFirst[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $asksFirst, 'ask before the transaction, or after the lock');
    }

    /** @return array<string, array{class-string, string}> what a transaction calls first, to wait */
    public static function whatIsCalledToWait(): array
    {
        return [
            'a shop that is being paid' => [VendorLedger::class, 'holdWhileThisSellerIsPaid'],
            'a payment that builds its order' => [OneOrderPerPayment::class, 'lockThePaymentRow'],
            'the payments of an order that is refunded' => [WhatAPaymentCovered::class, 'gatewayPaymentsHeldFor'],
        ];
    }

    /** @param class-string $class */
    #[DataProvider('whatIsCalledToWait')]
    public function test_what_is_called_to_wait_asks_nothing_first(string $class, string $method): void
    {
        $written = new ReflectionMethod($class, $method);
        $lines = array_slice(file($written->getFileName()), $written->getStartLine() - 1, $written->getEndLine() - $written->getStartLine() + 1);
        $beforeTheLock = explode('lockForUpdate(', implode('', $lines), 2);

        $this->assertCount(2, $beforeTheLock, "{$method} takes no lock any more");
        $this->assertDoesNotMatchRegularExpression(self::QUESTION, $beforeTheLock[0]);
    }
}
