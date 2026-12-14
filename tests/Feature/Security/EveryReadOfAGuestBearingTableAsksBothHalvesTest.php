<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/**
 * Four tables answer "whose row is this?" with TWO columns, and this is the census that says every query asks both (A2-10).
 *
 * `carts`, `orders`, `shipping_addresses` and `abandoned_cart_reminders` each carry `customer_id` AND `is_guest`, and the number in
 * `customer_id` means a different thing depending on the flag beside it: a `users.id` when the flag is 0, a `guest_users.id` when it is 1.
 * The two id spaces OVERLAP -- both are counters from 1 -- so customer 7 and guest 7 are different people holding the same number, and a
 * query that filters `customer_id` alone answers for whichever of the two it happens to find.
 *
 * That is not a theory: it was thirteen separate defects, each with its own reproducer -- the website's ongoing-order check, five reads of
 * one order, the signed-in track-order read, the coupon's usage counts, review eligibility and the first-order reward, the vendor's
 * "orders served" badge, the seller's customer look-up, the app's courier-review screen, the order-wise tracking page, the transaction
 * reports' customer filter, the website's cart reads and the two customer relations. Each was repaired by asking the whole question,
 * mostly through the scopes that exist for it (`Order::ownedByCustomer()`, `Cart::ownedBy()`).
 *
 * So this file is the guard that the family cannot come back quietly. It reads the source of `app/` and `Modules/` rather than running
 * anything, because what it is looking for is a query that was WRITTEN with half the question in it, and the half is visible in the text.
 *
 * WHAT IT ACCEPTS: a statement rooted at one of those four models (or its table through `DB::table()`) that mentions `customer_id` and
 * also mentions `is_guest` or one of the scopes that asks for it. WHAT IT NAMES: everything else, which is either a defect or an entry in
 * the map below with the reason it is not one.
 *
 * NOT CLAIMED: that asking both halves is the same as asking about the right person. A read can name both columns and still take the
 * number from a caller -- that is the A2-07 family, which `AGuestIdIsOneTheShopIssuedTest`, `EveryRouteThatTakesAGuestIdChecksItTest` and
 * `App\Services\Identity\GuestIdentifier` hold. This census is the other half: no read asks by `customer_id` alone.
 *
 * ALSO NOT CLAIMED: completeness over every way PHP can build a query. A statement assembled across several variables, or a raw SQL string,
 * is not matched by a reading of the text, and `tests/Feature/Cart/CartRowOwnershipTest`, `WebCustomerOrderOwnershipTest` and
 * `ApiCustomerOrderOwnershipTest` are the behavioural cover for the paths that matter most.
 */
class EveryReadOfAGuestBearingTableAsksBothHalvesTest extends TestCase
{
    /** The directories whose source is read. */
    private const THE_SOURCE = ['app', 'Modules'];

    /**
     * The four tables whose `customer_id` means nothing without `is_guest`, by model name and by table name.
     *
     * `Model::` has to be followed by a lower-case letter, because what roots a statement here is a QUERY, and a query begins with a
     * method: in Eloquent and in this codebase a method is camelCase and starts lower-case, where a constant is upper-case. Reading
     * `Order::PAYMENT_STATUSES` starts no query at all. What that cost is in `test_a_constant_of_those_models_is_not_a_query_root()`.
     */
    private const ROOTED_AT_A_GUEST_BEARING_TABLE = '/(?:\b(?:Cart|Order|ShippingAddress|AbandonedCartReminder)::[a-z]|DB::table\(\s*[\'"](?:carts|orders|shipping_addresses|abandoned_cart_reminders)[\'"])/';

    /** The ways a statement asks the other half: the column itself, or a scope whose body asks it. */
    private const ASKS_BOTH_HALVES = ['is_guest', 'ownedByCustomer', 'ownedBy(', 'ownedBy:'];

    /** How many lines after the root a statement may run before this reading gives up on finding its end. */
    private const LONGEST_STATEMENT = 25;

    /**
     * The reads that name `customer_id` without the flag on purpose, as the statement's opening line => why.
     *
     * Keyed by the line of code rather than by a line NUMBER, so that an edit anywhere above it does not turn the reason into a lie about
     * a different statement. `test_every_exemption_still_names_a_read_the_census_finds` keeps them honest.
     */
    private const WITHOUT_THE_FLAG_ON_PURPOSE = [
        "\$customerId = ShippingAddress::where('id', \$additionalData['address_id'])->value('customer_id');"
            => 'not an ownership question: a look-up by the address row\'s own primary key, which READS the id the address was made under '
            . 'so that a gateway calling back after the session is gone can be told whose payment it is settling. The address id comes from '
            . 'the stored payment, not from the request -- the lines just below say so -- and `is_guest` is already known there '
            . '(`$isGuestInOrder`), which is what makes this branch run at all.',

        'return app(OrderStorefront::class)->narrow(Order::query(), $market)->distinct()->count(\'customer_id\');'
            => 'a figure on a marketing bar, not a read of anybody\'s rows: it counts the distinct buyers a market has. Whether a guest '
            . 'checkout should count as one of that market\'s customers is an open question for the owner, written down in the method\'s own '
            . 'docblock and on the card -- narrowing it here would answer that question silently.',
    ];

    public function test_every_read_of_those_tables_asks_both_halves_of_the_question(): void
    {
        $byHalf = [];

        foreach ($this->readsOfAGuestBearingTable() as $read) {
            if (array_key_exists($read['opens'], self::WITHOUT_THE_FLAG_ON_PURPOSE)) {
                continue;
            }

            $byHalf[] = $read['in'] . ':' . $read['line'] . '  ->  ' . $read['opens'];
        }

        $this->assertSame(
            [],
            $byHalf,
            "These queries filter `customer_id` on a table that also carries `is_guest`, and ask neither it nor a scope that does:\n"
            . implode("\n", $byHalf),
        );
    }

    /**
     * An exemption whose line of code is no longer in the file it names is a reason nobody reads, and worse: it goes on exempting a
     * statement that may since have been rewritten into the defect it was written to excuse.
     */
    public function test_every_exemption_still_names_a_read_the_census_finds(): void
    {
        $found = array_column($this->readsOfAGuestBearingTable(), 'opens');

        $this->assertSame(
            [],
            array_values(array_diff(array_keys(self::WITHOUT_THE_FLAG_ON_PURPOSE), $found)),
            'these exemptions name no read the census finds -- delete them, or correct the line they were written for',
        );
    }

    /**
     * A constant of those four models is not a query, so it roots no statement -- and this is what it cost before the reading said so.
     *
     * `Order::PAYMENT_STATUSES` matched the old root. The reading then collected the lines after it looking for the end of a statement,
     * and what it collected was the audit context of {@see \App\Services\Fulfillment\OrderPaymentStatusByHand}, whose
     * `'customer_id' => ...` is an ARRAY KEY in a `record()` call and not a filter on anything. The census reported it as a read that
     * asks half the question, and the local net went red on it.
     *
     * Fifteen other constant reads were already in the source -- `Order::ORDER_STATUSES` and `Order::DELIVERY_CHARGE_RULES` in both order
     * panels and in all three seller APIs -- and were silent only because no `customer_id` happened to sit within the 25 lines after any
     * of them. Rooting on a method call takes all sixteen out and leaves every real root: 515 lines matched before, 499 after, and every
     * one of the sixteen it stops counting is a constant.
     */
    public function test_a_constant_of_those_models_is_not_a_query_root(): void
    {
        foreach ([
            '$to === Order::PAYMENT_STATUSES[0] ? self::RECORDED : self::UNRECORDED,',
            'if (!in_array($request[\'payment_status\'], Order::PAYMENT_STATUSES, true)) {',
            '\'order_status\' => [\'required\', Rule::in(Order::ORDER_STATUSES)],',
            '\'deliveryman_charge\' => Order::DELIVERY_CHARGE_RULES,',
        ] as $notAQuery) {
            $this->assertSame(
                0,
                preg_match(self::ROOTED_AT_A_GUEST_BEARING_TABLE, $notAQuery),
                'a constant read roots a statement, so whatever follows it is collected as though it were that statement: ' . $notAQuery,
            );
        }

        foreach ([
            'Order::where(\'customer_id\', $id)->get();',
            '$cart = Cart::query()->where($conditions)->first();',
            'ShippingAddress::find($id);',
            'DB::table(\'orders\')->where(\'customer_id\', $id)->first();',
            'Order::ownedByCustomer($customer)->latest()->get();',
            'AbandonedCartReminder::whereIn($ids)->get();',
        ] as $isAQuery) {
            $this->assertSame(
                1,
                preg_match(self::ROOTED_AT_A_GUEST_BEARING_TABLE, $isAQuery),
                'the census no longer roots a real query of one of the four tables: ' . $isAQuery,
            );
        }
    }

    /** A reading that matched nothing would pass whatever the source said, and these four tables are queried all over the application. */
    public function test_the_census_reads_the_whole_application(): void
    {
        $this->assertGreaterThan(
            200,
            $this->statementsRootedAtAGuestBearingTable(),
            'the census reads every statement rooted at one of those four tables, not a corner of the source',
        );
    }

    /**
     * Every statement rooted at one of the four tables that mentions `customer_id` and asks nothing about `is_guest`.
     *
     * @return list<array{in: string, line: int, opens: string}>
     */
    private function readsOfAGuestBearingTable(): array
    {
        $found = [];

        foreach ($this->statements() as $statement) {
            if (!str_contains($statement['text'], 'customer_id')) {
                continue;
            }

            foreach (self::ASKS_BOTH_HALVES as $asks) {
                if (str_contains($statement['text'], $asks)) {
                    continue 2;
                }
            }

            $found[] = ['in' => $statement['in'], 'line' => $statement['line'], 'opens' => $statement['opens']];
        }

        return $found;
    }

    private function statementsRootedAtAGuestBearingTable(): int
    {
        return count($this->statements());
    }

    /**
     * Every statement in the source whose first line names one of the four models or tables.
     *
     * A statement is that line and the lines after it up to the one that ends in `;`, which is what a fluent query chain looks like. A
     * line that is itself a comment roots nothing: the docblocks of this family NAME the scopes they tell you to use, and a census that
     * read them would report its own documentation.
     *
     * @return list<array{in: string, line: int, opens: string, text: string}>
     */
    private function statements(): array
    {
        static $statements = null;

        if ($statements !== null) {
            return $statements;
        }

        $statements = [];

        foreach (self::THE_SOURCE as $directory) {
            foreach ($this->phpFilesIn(base_path($directory)) as $file) {
                $lines = explode("\n", (string) file_get_contents($file));

                foreach ($lines as $index => $line) {
                    if ($this->isAComment($line) || preg_match(self::ROOTED_AT_A_GUEST_BEARING_TABLE, $line) !== 1) {
                        continue;
                    }

                    $statements[] = [
                        'in' => ltrim(str_replace(base_path(), '', $file), '/'),
                        'line' => $index + 1,
                        'opens' => trim($line),
                        'text' => $this->statementFrom(lines: $lines, start: $index),
                    ];
                }
            }
        }

        return $statements;
    }

    /** @param list<string> $lines */
    private function statementFrom(array $lines, int $start): string
    {
        $statement = [];

        for ($at = $start; $at < min($start + self::LONGEST_STATEMENT, count($lines)); $at++) {
            $statement[] = $lines[$at];

            if (str_ends_with(rtrim($lines[$at]), ';')) {
                break;
            }
        }

        return implode("\n", $statement);
    }

    private function isAComment(string $line): bool
    {
        $trimmed = ltrim($line);

        return str_starts_with($trimmed, '//')
            || str_starts_with($trimmed, '*')
            || str_starts_with($trimmed, '/*')
            || str_starts_with($trimmed, '#');
    }

    /** @return list<string> */
    private function phpFilesIn(string $directory): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $files = [];
        $tree = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($tree as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
