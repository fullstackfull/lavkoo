<?php

namespace Tests\Unit\Wallet;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A customer's wallet has ONE writer, and the four files that used to hold copies of that write now hand it over.
 *
 * Near-identical copies of this write drifted apart over time and every one of them lost a concurrent credit. The fix had two halves.
 * The first was that each copy read the balance under the customer's row lock and refused a debit that would take the wallet below
 * nothing. The second, the half that lasts, is that there is no longer anywhere for the next copy to drift from:
 * `App\Services\Customer\CustomerWalletWriter` reads and writes the balance, `App\Services\Customer\WalletPosting` shapes the amount,
 * and `App\Traits\CustomerTrait`, `App\Utils\CustomerManager`, `App\Utils\OrderManager` and
 * `App\Repositories\WalletTransactionRepository` keep their names and call it.
 *
 * Earlier this test asserted what was true rather than what was wanted -- five writers, each guarded -- and named the consolidation as
 * the work that remained. The consolidation is made, so the assertions are the end state's: the guards are asked of the one writer, and
 * each former copy is asked to hold NONE of them, which is a stronger thing to say about a delegate than that it is guarded.
 *
 * The broad scan of every form a money write can take lives in tests/Support/PlatformWriteScanner and is not repeated here.
 */
class OneWalletWriterTest extends TestCase
{
    /** The one file that may read and write a customer's wallet balance. */
    private const THE_WRITER = 'app/Services/Customer/CustomerWalletWriter.php';

    /**
     * The four files that held a copy of this write, and the method in each that now hands it over.
     *
     * The method is named because the file is not the unit: `CustomerManager` writes the LOYALTY balance in the same class and takes
     * the row lock to do it, so a rule read over the whole file would be answered by the wrong method. Each of these bodies is read on
     * its own.
     *
     * @var array<string, string> file => the method that used to write the balance itself
     */
    private const THE_FORMER_COPIES = [
        'app/Traits/CustomerTrait.php' => 'createWalletTransaction',
        'app/Utils/CustomerManager.php' => 'create_wallet_transaction',
        'app/Utils/OrderManager.php' => 'createWalletTransaction',
        'app/Repositories/WalletTransactionRepository.php' => 'addWalletTransaction',
    ];

    /**
     * What a delegate may not contain. Each is a piece of the write itself, and a delegate that has grown one again has stopped being
     * a delegate -- which is the only way this consolidation can be undone quietly.
     *
     * @var array<string, string> the form => why it may not be here
     */
    private const NO_DELEGATE_MAY_HOLD = [
        'wallet_balance' => 'names the balance column, which only the one writer may read or write',
        'CustomerBalanceLock::apply(' => 'takes the row lock itself, so there are two places that decide what is locked',
        'WalletOverdraft::refuses(' => 'judges an overdraft itself, against a balance the one writer did not hand it',
        'new WalletTransaction(' => 'builds a ledger row itself, which is a row no lock stands behind',
        'DB::beginTransaction(' => 'opens its own transaction instead of going through the lock service',
        'DB::transaction(' => 'opens its own transaction instead of going through the lock service',
    ];

    /**
     * The generic repository create required by RepositoryInterface. It takes a row already built by its caller, never reads or
     * writes `wallet_balance`, and nothing in the application calls it, so it cannot lose an update. It is named here so that
     * its appearance in a scan is a known fact rather than a new one.
     */
    private const KNOWN_EXCEPTION = 'app/Repositories/WalletTransactionRepository.php';

    /**
     * Where the one writer's CREDIT arithmetic lives.
     *
     * It keeps its shaping in WalletPosting on purpose -- the lost update and the row that disagreed with the balance were both in the
     * writing, and holding the arithmetic apart is what lets one locked writer serve every caller, each with the formula it has always
     * used -- so that is where its credit is rounded.
     */
    private const CREDIT_ARITHMETIC = 'app/Services/Customer/WalletPosting.php';

    /** Where a wallet balance is read and written: a file other than the one writer has no business doing either. */
    private const BALANCE_ARITHMETIC = 'wallet_balance[^\n]*(\+|-)[^\n]*(credit|debit|bonus|amount)|(credit|debit|bonus)[^\n]*wallet_balance\s*=';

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
     * The two guards, in the one writer. The lock is what makes a second writer wait and then read what the first committed; the
     * overdraft refusal is what keeps a debit from taking a wallet below nothing. A writer with the lock and without the refusal is
     * the hole this writer shipped with, so neither half is optional.
     */
    public function test_the_one_writer_locks_the_balance_and_refuses_an_overdraft(): void
    {
        $source = (string) file_get_contents(base_path(self::THE_WRITER));

        $this->assertStringContainsString('CustomerBalanceLock::apply(', $source, self::THE_WRITER . " writes a wallet balance without taking the customer's row lock.");
        $this->assertStringContainsString('WalletOverdraft::refuses(', $source, self::THE_WRITER . ' writes a wallet balance without refusing an overdraft.');
        $this->assertStringNotContainsString('DB::beginTransaction(', $source, self::THE_WRITER . ' opens its own transaction instead of going through the lock service.');
    }

    /**
     * One unit for the credit (E-16).
     *
     * Each of the five copies computed its credit where it stood and none rounded it, so one reward reached the ledger as whatever
     * float the path's own conversion produced. `WalletMinorUnit::credited()` is the one helper the shaping rounds through, and it
     * hands the amount straight back while `gcc.wallet.credits_in_the_markets_minor_unit` is off, which is how it ships -- so this
     * asserts the SEAM is there, and `Tests\Feature\Wallet\EveryWriterCreditsTheSameAmountTest` asserts what comes through it in both
     * positions of the switch.
     */
    public function test_the_credit_is_rounded_through_the_one_helper(): void
    {
        $source = self::codeWithoutComments((string) file_get_contents(base_path(self::CREDIT_ARITHMETIC)));

        $this->assertStringContainsString(
            'WalletMinorUnit::credited(',
            $source,
            self::CREDIT_ARITHMETIC . ' works out a wallet credit without the one helper that says what unit a market counts money in.',
        );
    }

    /**
     * Each former copy hands the write over and keeps none of it.
     *
     * Asked of the METHOD and not the file, and of its code with the comments taken out: every one of these methods describes in its
     * docblock the write it used to make, and a rule that read the prose would be answered by the description of the defect. The
     * string literals are KEPT here, unlike in the file-wide scans below, because one of the forms a copy of this write takes is
     * `update(['wallet_balance' => ...])` -- the form the repository's copy used -- and that is a string.
     */
    #[DataProvider('theFormerCopies')]
    public function test_every_former_copy_hands_the_write_over_and_keeps_none_of_it(string $file, string $method): void
    {
        $body = self::withoutComments("<?php\n" . self::bodyOf($file, $method));

        $this->assertNotSame('', trim($body), "{$file} has no {$method}() to read: the delegate has been renamed or removed.");

        $this->assertStringContainsString(
            'CustomerWalletWriter::write(',
            $body,
            "{$file}::{$method}() no longer hands the wallet write to the one writer.",
        );

        foreach (self::NO_DELEGATE_MAY_HOLD as $form => $why) {
            $this->assertStringNotContainsString($form, $body, "{$file}::{$method}() {$why}.");
        }
    }

    /** A ledger row built outside the one writer is a balance nobody locked. */
    public function test_a_wallet_transaction_is_built_only_by_the_one_writer(): void
    {
        $allowed = [self::THE_WRITER, self::KNOWN_EXCEPTION];

        $found = array_values(array_filter(
            $this->filesMatching('new WalletTransaction\(|WalletTransaction::create\(|walletTransaction->create\('),
            static fn (string $file): bool => !in_array($file, $allowed, true),
        ));

        $this->assertSame([], $found, 'a ledger row is being built outside the one wallet writer: ' . implode(', ', $found));
    }

    /** The same for the arithmetic itself, which is what has to happen under the lock. */
    public function test_a_new_wallet_balance_is_worked_out_only_by_the_one_writer(): void
    {
        $found = array_values(array_filter(
            $this->filesMatching(self::BALANCE_ARITHMETIC),
            static fn (string $file): bool => $file !== self::THE_WRITER,
        ));

        $this->assertSame([], $found, 'a wallet balance is being worked out outside the one wallet writer: ' . implode(', ', $found));
    }

    /**
     * The count itself, so that a second writer is a failing change. There is nothing left to fold in: this number may not rise.
     */
    public function test_no_further_writer_has_arrived(): void
    {
        $writers = array_values(array_unique(array_merge(
            $this->filesMatching(self::BALANCE_ARITHMETIC),
            $this->filesMatching('new WalletTransaction\(|WalletTransaction::create\(|walletTransaction->create\('),
        )));
        $unexpected = array_values(array_diff($writers, [self::THE_WRITER, self::KNOWN_EXCEPTION]));

        $this->assertSame([], $unexpected, 'a wallet writer this test does not know about: ' . implode(', ', $unexpected));
        $this->assertContains(self::THE_WRITER, $writers, 'the one wallet writer no longer writes a wallet balance');
    }

    /**
     * One method's body, brace by brace, so that a rule about a method is not answered by its neighbour. The file is read as text
     * rather than reflected on, because what is being asked is what the SOURCE holds.
     */
    private static function bodyOf(string $file, string $method): string
    {
        $source = (string) file_get_contents(base_path($file));
        $at = strpos($source, ' function ' . $method . '(');
        if ($at === false) {
            return '';
        }

        $open = strpos($source, '{', $at);
        if ($open === false) {
            return '';
        }

        $depth = 0;
        for ($cursor = $open; $cursor < strlen($source); $cursor++) {
            $depth += (int) ($source[$cursor] === '{') - (int) ($source[$cursor] === '}');
            if ($depth === 0) {
                return substr($source, $open, $cursor - $open + 1);
            }
        }

        return '';
    }

    /**
     * The file's code with its comments and string literals taken out, so that a rule DESCRIBED in a docblock --
     * App\Services\Wallet\Reconciliation\LedgerSpec states this very arithmetic in prose -- is not counted as a write of it.
     */
    private static function codeWithoutComments(string $source): string
    {
        $clean = '';
        foreach (@token_get_all($source) ?: [] as $token) {
            if (!is_array($token)) {
                $clean .= $token;
                continue;
            }
            if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $clean .= "\n";
                continue;
            }
            if (in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], true)) {
                $clean .= "''";
                continue;
            }
            $clean .= $token[1];
        }

        return $clean;
    }

    /** The same, with the string literals left in place: see test_every_former_copy_hands_the_write_over_and_keeps_none_of_it. */
    private static function withoutComments(string $source): string
    {
        $clean = '';
        foreach (@token_get_all($source) ?: [] as $token) {
            if (!is_array($token)) {
                $clean .= $token;
                continue;
            }
            $clean .= in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? "\n" : $token[1];
        }

        return $clean;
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
                if (preg_match('/' . $pattern . '/', self::codeWithoutComments((string) file_get_contents($file->getPathname()))) === 1) {
                    $matched[] = str_replace($root . '/', '', $file->getPathname());
                }
            }
        }

        sort($matched);

        return $matched;
    }
}
