<?php

namespace Tests\Feature\Storefront;

use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * E-05 is only true while every place that writes a wallet or loyalty ledger row asks LedgerAttribution for what stands behind it, and every caller that knows its order,
 * checkout, refund, payment or staff member says so. This reads the source of the application and fails when a ledger writer stops asking, when a new writer appears that
 * does not ask, or when a caller drops (or changes) the origin it passes. A caller that cannot say it is listed with the reason, so that adding one is a decision and not an
 * accident.
 */
class LedgerWritersAskForAttributionTest extends TestCase
{
    /**
     * The names the census reads: the six writers of the two ledgers (OrderManager and CustomerTrait share one name), and
     * `nameTheSourceOf`, which is not a writer of a row but the other way a row gets its attribution -- the stamp a till's debit is
     * given once its order exists. A caller that stopped stamping would otherwise leave this census unchanged.
     *
     * The generic `add()` of a repository is not a writer of a ledger; nothing calls it for one.
     *
     * @var list<string>
     */
    private const WRITER_FUNCTIONS = ['create_wallet_transaction', 'createWalletTransaction', 'addWalletTransaction', 'create_loyalty_point_transaction', 'addLoyaltyPointTransaction', 'nameTheSourceOf'];

    /**
     * The two writers whose method names are too common to match on their own: `record(` and `write(` would also catch
     * VendorLedger::record, which is the seller ledger and nothing to do with this one. These are matched only when the call is
     * qualified with the class, which is how every caller writes it.
     *
     * @var array<string, list<string>>
     */
    private const QUALIFIED_WRITER_FUNCTIONS = [
        'CustomerPointsWriter' => ['write'],
        'CustomerWalletWriter' => ['record', 'write'],
    ];

    /**
     * The files that hold a writer, with the number of places in each that ask LedgerAttribution for the columns of the row.
     *
     * TWO, where there were six, and they are the two writers of the two balances. `App\Utils\OrderManager`,
     * `App\Traits\CustomerTrait`, `App\Repositories\WalletTransactionRepository` and `App\Utils\CustomerManager` each held a copy of
     * the wallet write and now hand it to `App\Services\Customer\CustomerWalletWriter`; `App\Utils\CustomerManager` and
     * `App\Repositories\LoyaltyPointTransactionRepository` each held a copy of the POINTS write and now hand it to
     * `App\Services\Customer\CustomerPointsWriter`. All five still CALL a writer, so they are still read as callers -- each passes on
     * the origin it was handed, which is what puts them in CALLERS_GIVEN_THEIR_ORIGIN below.
     *
     * @var array<string, int>
     */
    private const WRITERS = [
        'app/Services/Customer/CustomerPointsWriter.php' => 1,
        'app/Services/Customer/CustomerWalletWriter.php' => 1,
    ];

    /**
     * The origin each caller passes, as the names of the LedgerOrigin factories it uses, per file. A file with a caller that passes none is in CALLERS_WITHOUT_AN_ORIGIN.
     *
     * @var array<string, list<string>>
     */
    private const ORIGINS = [
        // The wallet checkout debit lives inside OrderManager::generateOrder's transaction, so an order refused for stock takes nothing from the wallet: the `checkout`
        // origin is passed there, and RestAPI/v1/OrderController and Web/WebController call no ledger writer at all. Moving that debit back out changes this list.

        'app/Utils/module-helper.php' => ['payment'],
        'app/Utils/OrderManager.php' => ['checkout', 'order'],
        'app/Traits/OrderEditManager.php' => ['order'],
        'app/Services/RefundStatusService.php' => ['refund'],
        'app/Http/Controllers/Admin/Customer/CustomerWalletController.php' => ['by'],
        // What a cancelled order gives back to the wallet is credited by one service for both order panels, so its origin is passed there
        // once and is not among either panel's own.
        'app/Services/Refund/CancellationRefund.php' => ['order'],
        'app/Http/Controllers/Admin/Order/OrderController.php' => ['order'],
        'app/Http/Controllers/Admin/Order/RefundController.php' => ['refund'],
        // The points of a delivery are credited by one service for the five channels that each did it, and the courier's app beside them.
        'app/Services/Loyalty/PointsOfADelivery.php' => ['order'],
        // Both panel tills write their counter sale through the one service, so the pair a till passes -- `by` for the wallet debit
        // the cashier takes, `order` for the stamp that names the sale it paid for -- is passed once, where the sale is written,
        // and neither point-of-sale controller passes any origin at all now.
        'app/Services/Pos/TillSaleWriter.php' => ['by', 'order'],
        'app/Http/Controllers/Vendor/Order/OrderController.php' => ['order'],
        // What an edited order gives back to the wallet is credited by one service for the seller panel and the seller app, so its origin is
        // passed there once.
        'app/Services/Orders/SettlingAnEditedOrder.php' => ['order'],
        'app/Http/Controllers/Vendor/RefundController.php' => ['refund'],
        // The two seller-API routes, added when `refunded` was given the branch and the points both panels have: the kind is `refund`,
        // the same kind the two panels and `RefundStatusService` pass, because what stands behind the movement is the refund request.
        'app/Http/Controllers/RestAPI/v2/seller/RefundController.php' => ['refund'],
        'app/Http/Controllers/RestAPI/v3/seller/RefundController.php' => ['refund'],
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php' => ['order'],
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php' => ['order', 'order'],
        'app/Http/Controllers/RestAPI/v3/seller/POSController.php' => ['by', 'order'],
    ];

    /**
     * The callers that pass no origin, with why. **The list is empty, and that is the point: every caller of a ledger writer now says
     * what its movement is for.** Two of them used to be here and each is accounted for above instead.
     *
     * The seller app's point of sale takes the money before its order exists, as both panels do, and names the order afterwards with
     * the stamp -- `by` for the debit, `order` for the stamp. Its actor comes from the principal the token resolves to, because that
     * app logs no guard in.
     *
     * The conversion of points has none of the three sources this ledger otherwise records: it is the customer moving their own money
     * between two of their own balances. Its two rows are given one id of their own, minted in PointsToWalletConversion, and both carry
     * it, so a reader walks from the credit to the debit and back. It is split across three files -- that service debits the points,
     * inside the transaction that credits the wallet, and each loyalty controller passes the wallet credit into it as a closure -- which
     * is why the `conversion` origin appears once in each of the three rather than twice in each controller.
     *
     * A new caller that can say nothing goes here, with its reason, so that adding one is a decision and not an accident.
     *
     * @var array<string, int>
     */
    private const CALLERS_WITHOUT_AN_ORIGIN = [];

    /**
     * The callers that pass an origin they were HANDED, rather than one they build: the kind is not written at the call, so this reader
     * cannot name it, and what it can say is that an `origin:` is passed at all.
     *
     * Three of them are parts of a points conversion. The id the pair of rows shares has to be minted in ONE place or the two would name
     * two different conversions: PointsToWalletConversion mints it and hands it both to the closure each controller passes in and to its
     * own debit of the points, so all three calls pass a variable. Which place that is, and that there is only one, is asserted
     * separately (test_the_id_a_conversions_two_rows_share_is_minted_in_one_place). A caller that dropped the argument would fall into
     * CALLERS_WITHOUT_AN_ORIGIN and break that list instead.
     *
     * The rest are the files that used to hold a copy of a balance write and now hand it over. A delegate is handed an origin by its own
     * caller and passes it straight on, which is the one thing it may do with it: asking LedgerAttribution itself would be a second
     * reading of what stands behind one row. They are on this list rather than among the WRITERS above because that is now exactly what
     * they are -- callers. `CustomerManager` is two because it holds two of them, the wallet's and the points'.
     *
     * @var array<string, int>
     */
    private const CALLERS_GIVEN_THEIR_ORIGIN = [
        'app/Http/Controllers/RestAPI/v1/UserLoyaltyController.php' => 1,
        'app/Http/Controllers/Web/UserLoyaltyController.php' => 1,
        'app/Repositories/LoyaltyPointTransactionRepository.php' => 1,
        'app/Repositories/WalletTransactionRepository.php' => 1,
        'app/Services/Loyalty/PointsRecordedOnTheLines.php' => 1,
        'app/Services/Loyalty/PointsToWalletConversion.php' => 1,
        'app/Traits/CustomerTrait.php' => 1,
        'app/Utils/CustomerManager.php' => 2,
        'app/Utils/OrderManager.php' => 1,
    ];

    /** @return array<string, string> the source of every PHP file of the application, by its path from the root */
    private function sources(): array
    {
        $sources = [];

        foreach (['app', 'Modules'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php') {
                    $sources[str_replace(base_path() . '/', '', $file->getPathname())] = (string) file_get_contents($file->getPathname());
                }
            }
        }

        return $sources;
    }

    /** @return list<array{file: string, writer: string, arguments: string}> every call of a writer, with the text of its arguments */
    private function callsOfTheWriters(): array
    {
        $calls = [];

        foreach ($this->sources() as $file => $source) {
            if (!preg_match('/' . implode('|', [...self::WRITER_FUNCTIONS, ...array_keys(self::QUALIFIED_WRITER_FUNCTIONS)]) . '/', $source)) {
                continue;
            }

            $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn (PhpToken $token): bool => !$token->isIgnorable()));

            foreach ($tokens as $index => $token) {
                $followedByCall = ($tokens[$index + 1]->text ?? '') === '(' && !($tokens[$index - 1] ?? null)?->is(T_FUNCTION);
                $isCall = $token->is(T_STRING) && $followedByCall
                    && (in_array($token->text, self::WRITER_FUNCTIONS, true) || $this->isQualifiedWriterCall(tokens: $tokens, index: $index));

                if ($isCall) {
                    $calls[] = ['file' => $file, 'writer' => $token->text, 'arguments' => $this->argumentsAfter(tokens: $tokens, open: $index + 1)];
                }
            }
        }

        return $calls;
    }

    /**
     * Whether the name at this index is one of the qualified writer's methods, called on that class: `Class :: method (`.
     *
     * @param list<PhpToken> $tokens
     */
    private function isQualifiedWriterCall(array $tokens, int $index): bool
    {
        if (($tokens[$index - 1]->text ?? '') !== '::') {
            return false;
        }

        $class = $tokens[$index - 2]->text ?? '';

        return in_array($tokens[$index]->text, self::QUALIFIED_WRITER_FUNCTIONS[$class] ?? [], true);
    }

    /** @param list<PhpToken> $tokens */
    private function argumentsAfter(array $tokens, int $open): string
    {
        $depth = 0;
        $text = '';

        for ($index = $open; $index < count($tokens); $index++) {
            $depth += $tokens[$index]->text === '(' ? 1 : ($tokens[$index]->text === ')' ? -1 : 0);
            $text .= $tokens[$index]->text . ' ';

            if ($depth === 0) {
                return $text;
            }
        }

        return $text;
    }

    public function test_every_writer_asks_for_the_columns_of_the_row_it_saves(): void
    {
        $sources = $this->sources();

        foreach (self::WRITERS as $file => $places) {
            $this->assertSame($places, substr_count($sources[$file], 'app(LedgerAttribution::class)->of('), "{$file} has to ask LedgerAttribution once for each row it writes");
        }
    }

    public function test_no_other_code_writes_a_row_of_either_ledger(): void
    {
        $writes = '/new\s+(WalletTransaction|LoyaltyPointTransaction)\b|\b(WalletTransaction|LoyaltyPointTransaction)::(create|insert|forceCreate|firstOrCreate|updateOrCreate)\b|table\(\s*[\'"](wallet_transactions|loyalty_point_transactions)[\'"]\s*\)\s*->\s*(insert|insertGetId|upsert)/';
        $strangers = [];

        foreach ($this->sources() as $file => $source) {
            if (preg_match($writes, $source) === 1 && !array_key_exists($file, self::WRITERS)) {
                $strangers[] = $file;
            }
        }

        $this->assertSame([], $strangers, 'a new writer of a ledger has to take an origin and ask LedgerAttribution for the columns of its row');
    }

    /**
     * The two rows of one conversion name the SAME conversion, which holds only while one place mints the id they share.
     *
     * A second `LedgerOrigin::conversion()` anywhere would be a second id: the wallet credit would name one conversion and the points
     * debit another, and the pair a reconciler is meant to walk between would be two halves that point at nothing. The one place is the
     * service that writes both rows in one transaction.
     */
    public function test_the_id_a_conversions_two_rows_share_is_minted_in_one_place(): void
    {
        $minted = [];

        foreach ($this->sources() as $file => $source) {
            $count = preg_match_all('/LedgerOrigin\s*::\s*conversion\s*\(/', $source);

            if ($count > 0) {
                $minted[$file] = $count;
            }
        }

        $this->assertSame(['app/Services/Loyalty/PointsToWalletConversion.php' => 1], $minted);
    }

    public function test_every_caller_that_knows_what_stands_behind_its_movement_says_so_and_with_the_right_kind_of_origin(): void
    {
        $origins = [];
        $withoutOrigin = [];
        $givenTheirOrigin = [];

        foreach ($this->callsOfTheWriters() as $call) {
            if (preg_match_all('/LedgerOrigin\s*::\s*(order|checkout|refund|payment|conversion|by)\s*\(/', $call['arguments'], $found) === 0) {
                // An `origin:` whose kind is not written at the call: it was handed to this caller, which is a different thing from
                // passing none, and the two were indistinguishable here until a conversion's two rows had to share one id.
                // `\borigin\s*:` and not `origin:`: the argument text is tokens joined with spaces, so a named argument reads `origin : $x`.
                if (preg_match('/\borigin\s*:/', $call['arguments']) === 1) {
                    $givenTheirOrigin[$call['file']] = ($givenTheirOrigin[$call['file']] ?? 0) + 1;
                } else {
                    $withoutOrigin[$call['file']] = ($withoutOrigin[$call['file']] ?? 0) + 1;
                }

                continue;
            }

            $origins[$call['file']] = [...($origins[$call['file']] ?? []), ...$found[1]];
        }

        foreach ($origins as &$kinds) {
            sort($kinds);
        }
        unset($kinds);
        ksort($origins);
        ksort($withoutOrigin);
        ksort($givenTheirOrigin);
        $expected = self::ORIGINS;
        foreach ($expected as &$kinds) {
            sort($kinds);
        }
        unset($kinds);
        ksort($expected);
        $expectedWithout = self::CALLERS_WITHOUT_AN_ORIGIN;
        ksort($expectedWithout);
        $expectedGiven = self::CALLERS_GIVEN_THEIR_ORIGIN;
        ksort($expectedGiven);

        $this->assertSame($expected, $origins, 'the origin each caller passes: a caller that stopped passing one, or passes another kind, changes this');
        $this->assertSame($expectedWithout, $withoutOrigin, 'a caller with no origin has to be listed here with the reason, and one that now passes an origin has to be taken off the list');
        $this->assertSame($expectedGiven, $givenTheirOrigin, 'a caller that passes an origin it was handed has to be listed here: dropping the argument moves it to the list above');
    }
}
