<?php

namespace Tests\Unit\Loyalty;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MethodSource;
use Tests\TestCase;

/**
 * A customer's loyalty points have ONE writer, and the two files that used to hold copies of that write now hand it over.
 *
 * The two copies -- `App\Repositories\LoyaltyPointTransactionRepository::addLoyaltyPointTransaction` and
 * `App\Utils\CustomerManager::create_loyalty_point_transaction` -- both took the customer's row lock, so neither lost a credit; what
 * they lost was each other. They had already been made to agree, one question at a time, about the rate an order earns at
 * (`LoyaltyEarning`), about a refund that would take the balance below zero (`WhenARefundWouldTakePointsBelowZero`) and about which
 * market's account a movement belongs to (`MarketBalanceAuthority`) -- three rounds of making two copies say the same thing. One of
 * them was left: the repository refused a movement of nothing and `CustomerManager` wrote a row of two zeroes, so an order worth less
 * than one point left a ledger row through the seller APIs and none through the panels.
 *
 * `App\Services\Customer\CustomerPointsWriter` is now the one place the balance is read and written, and it keeps the refusal. This
 * file asks the two guards of it, and asks of each former copy that it holds NONE of the write -- which is a stronger thing to say
 * about a delegate than that it is guarded.
 *
 * The census of which FILES write `users.loyalty_point` at all, in every form a write can take, is
 * {@see \Tests\Feature\Fulfillment\WalletBalanceWritersTest} and is not repeated here. The wallet's half of the same claim is
 * {@see \Tests\Unit\Wallet\OneWalletWriterTest}.
 */
class OnePointsWriterTest extends TestCase
{
    /** The one file that may read and write a customer's loyalty points. */
    private const THE_WRITER = 'app/Services/Customer/CustomerPointsWriter.php';

    /**
     * The two files that held a copy of this write, and the method in each that now hands it over.
     *
     * The method is named because the file is not the unit: `CustomerManager` holds a delegate of the WALLET write in the same class,
     * and the repository holds the generic `add()` its interface requires, so a rule read over either whole file would be answered by
     * the wrong method.
     *
     * @var array<string, string> file => the method that used to write the points itself
     */
    private const THE_FORMER_COPIES = [
        'app/Repositories/LoyaltyPointTransactionRepository.php' => 'addLoyaltyPointTransaction',
        'app/Utils/CustomerManager.php' => 'create_loyalty_point_transaction',
    ];

    /**
     * What a delegate may not contain. Each is a piece of the write itself, and a delegate that has grown one again has stopped being a
     * delegate -- which is the only way this consolidation can be undone quietly.
     *
     * @var array<string, string> the form => why it may not be here
     */
    private const NO_DELEGATE_MAY_HOLD = [
        'loyalty_point' => 'names the points column, which only the one writer may read or write',
        'CustomerBalanceLock::apply(' => 'takes the row lock itself, so there are two places that decide what is locked',
        'WhenARefundWouldTakePointsBelowZero' => 'judges a refund against the balance itself, which is the rule the one writer holds',
        'LoyaltyPointTransaction' => 'touches the ledger model itself, which is a row no lock stands behind',
        'MarketBalanceAuthority' => 'decides which market\'s account a movement belongs to, which the one writer reads off the row',
        'DB::beginTransaction(' => 'opens its own transaction instead of going through the lock service',
        'DB::transaction(' => 'opens its own transaction instead of going through the lock service',
    ];

    /**
     * The generic repository create required by RepositoryInterface. It takes a row already built by its caller, never reads or writes
     * `loyalty_point`, and nothing in the application calls it, so it cannot lose an update. It is named here so that its appearance in
     * a scan is a known fact rather than a new one.
     */
    private const KNOWN_EXCEPTION = 'app/Repositories/LoyaltyPointTransactionRepository.php';

    /** Where a row of the points ledger is built. */
    private const BUILDS_A_POINTS_ROW = 'new LoyaltyPointTransaction\(|LoyaltyPointTransaction::create\(|LoyaltyPointTransaction::query\(\)->create\(|loyaltyPointTransaction->create\(';

    /** @return array<string, array{0: string, 1: string}> */
    public static function theFormerCopies(): array
    {
        $cases = [];
        foreach (self::THE_FORMER_COPIES as $file => $method) {
            $cases[$file] = [$file, $method];
        }

        return $cases;
    }

    /**
     * The guards, in the one writer. The lock is what makes a second writer wait and then read what the first committed; the refund rule
     * is what decides whether a debit may take the balance below nothing, and the conversion guard is what refuses one that would.
     */
    public function test_the_one_writer_locks_the_balance_and_asks_the_two_point_guards(): void
    {
        $source = (string) file_get_contents(base_path(self::THE_WRITER));

        $this->assertStringContainsString('CustomerBalanceLock::apply(', $source, self::THE_WRITER . " writes a points balance without taking the customer's row lock.");
        $this->assertStringContainsString('WhenARefundWouldTakePointsBelowZero::debitFor(', $source, self::THE_WRITER . ' writes a refund debit without asking what a refund below zero should do.');
        $this->assertStringContainsString("'point_to_wallet'", $source, self::THE_WRITER . ' no longer refuses a conversion of more points than are held.');
        $this->assertStringNotContainsString('DB::beginTransaction(', $source, self::THE_WRITER . ' opens its own transaction instead of going through the lock service.');
    }

    /**
     * Each former copy hands the write over and keeps none of it. Asked of the METHOD and not the file, and of its code with the
     * comments taken out: both methods describe in their docblock the write they used to make.
     */
    #[DataProvider('theFormerCopies')]
    public function test_every_former_copy_hands_the_write_over_and_keeps_none_of_it(string $file, string $method): void
    {
        $body = MethodSource::withoutComments(MethodSource::bodyOf($file, $method));

        $this->assertNotSame('', trim($body), "{$file} has no {$method}() to read: the delegate has been renamed or removed.");

        $this->assertStringContainsString(
            'CustomerPointsWriter::write(',
            $body,
            "{$file}::{$method}() no longer hands the points write to the one writer.",
        );

        foreach (self::NO_DELEGATE_MAY_HOLD as $form => $why) {
            $this->assertStringNotContainsString($form, $body, "{$file}::{$method}() {$why}.");
        }
    }

    /** A ledger row built outside the one writer is a balance nobody locked. */
    public function test_a_points_row_is_built_only_by_the_one_writer(): void
    {
        $allowed = [self::THE_WRITER, self::KNOWN_EXCEPTION];

        $found = array_values(array_filter(
            $this->filesMatching(self::BUILDS_A_POINTS_ROW),
            static fn (string $file): bool => !in_array($file, $allowed, true),
        ));

        $this->assertSame([], $found, 'a points ledger row is being built outside the one writer: ' . implode(', ', $found));
        $this->assertContains(self::THE_WRITER, $this->filesMatching(self::BUILDS_A_POINTS_ROW), 'the one points writer no longer writes a ledger row');
    }

    /** @return list<string> the repository-relative paths of app and module files matching the pattern */
    private function filesMatching(string $pattern): array
    {
        $root = base_path();
        $matched = [];

        foreach (['app', 'Modules'] as $directory) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                if (preg_match('/' . $pattern . '/', MethodSource::withoutComments((string) file_get_contents($file->getPathname()))) === 1) {
                    $matched[] = str_replace($root . '/', '', $file->getPathname());
                }
            }
        }

        sort($matched);

        return $matched;
    }
}
