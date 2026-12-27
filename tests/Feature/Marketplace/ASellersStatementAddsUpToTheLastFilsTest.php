<?php

namespace Tests\Feature\Marketplace;

use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/**
 * The seller's statement, its totals and the file of it, in an account of dinars, of riyals and of both (d:146, K-04).
 *
 * Every figure was cut to two decimals on its own. In dinars that took a few fils off each line and a different few off their sum, so a statement did not add
 * up to its own totals: sales of 12.220, 7.005 and 0.335 were listed as 12.22, 7.01 and 0.34, which is 19.57, under a total of 19.56, and their commissions
 * as 0.92, 0.53 and 0.03, which is 1.48, under 1.47.
 *
 * An account of two currencies is given no one figure of money (K-04), and three things about it did not hold. A filter that left entries of one currency
 * gave the balances of both as one number again: 93.01 riyals and 11.30 dinars were a balance of "104.31". Each line showed a running balance that adds the
 * two. And the count of the entries was withheld with the money, though the released seller app prints that count whatever the currencies are.
 *
 * The entries are written by the ledger itself, so the balances read here are the ones it keeps.
 */
class ASellersStatementAddsUpToTheLastFilsTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use SellsInSeveralCurrencies;

    /** What a sale leaves before and after its commission, in dinars. */
    private const SALES_IN_DINARS = [[12.22, 0.917], [7.005, 0.525], [0.335, 0.025]];

    /** 7.5% of 100.55 has a fourth decimal, which the ledger keeps and a riyal does not have. */
    private const A_SALE_IN_RIYALS = [100.55, 7.5413];

    private const TABLES_OF_THE_BOOKS = ['vendor_ledger_entries', 'order_item_commissions', 'vendor_payout_requests'];

    private int $lines = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        foreach (self::TABLES_OF_THE_BOOKS as $table) {
            Schema::dropIfExists($table);
        }
        $this->createSellerLedgerTables();
    }

    protected function tearDown(): void
    {
        foreach (self::TABLES_OF_THE_BOOKS as $table) {
            Schema::dropIfExists($table);
        }
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    public function test_the_lines_of_a_statement_in_dinars_add_up_to_its_totals_and_its_balance(): void
    {
        foreach (self::SALES_IN_DINARS as [$sale, $commission]) {
            $this->earn('KWD', $sale, $commission);
        }

        ['summary' => $summary, 'entries' => $entries] = $this->statement();

        $this->assertEquals(['entries' => 6, 'credits' => 19.56, 'debits' => 1.467, 'net' => 18.093], $summary['range']);
        $this->assertEquals(['pending' => 18.093, 'available' => 0, 'reserved' => 0, 'paid' => 0, 'balance' => 18.093], $summary['buckets']);
        $this->assertSame('KWD', $summary['currency']);

        $this->assertEquals([0.335, 7.005, 12.22], array_values(array_filter(array_column($entries, 'credit'))), 'newest first, each to the fils');
        $this->assertEquals([0.025, 0.525, 0.917], array_values(array_filter(array_column($entries, 'debit'))));
        $this->assertSame($summary['range']['credits'], round(array_sum(array_column($entries, 'credit')), 6), 'the credits above are the credits listed');
        $this->assertSame($summary['range']['debits'], round(array_sum(array_column($entries, 'debit')), 6), 'and so are the debits');
        $this->assertSame($summary['range']['net'], round($summary['range']['credits'] - $summary['range']['debits'], 6), 'the net is what is between them');
        $this->assertSame($summary['buckets']['balance'], $entries[0]['balance_after'], 'and the last line leaves the balance of the account');
    }

    public function test_the_lines_and_the_file_are_written_in_the_language_of_the_reader(): void
    {
        $this->earn('SAR', ...self::A_SALE_IN_RIYALS);
        DB::table('vendor_ledger_entries')->where('entry_type', 'commission_charge')->update(['description' => 'legacy_seller_percentage']);
        DB::table('vendor_ledger_entries')->where('entry_type', 'order_earning')->update(['description' => 'Order #106000']);
        DB::table('business_settings')->updateOrInsert(['type' => 'language'], ['value' => json_encode([['id' => 1, 'name' => 'Arabic', 'direction' => 'rtl', 'code' => 'sa', 'status' => 1, 'default' => true]])]);
        Cache::flush();
        $this->withHeader('lang', 'ar');

        $entries = array_column($this->statement()['entries'], 'description', 'entry_type');
        [, $charge, $earning] = $this->file();

        foreach (['commission_charge' => [$charge, '/^[^a-z_]+$/i'], 'order_earning' => [$earning, '/^[^a-z_]+ #106000$/i']] as $kind => [$line, $inArabic]) {
            $this->assertMatchesRegularExpression($inArabic, $entries[$kind]);
            $this->assertSame($entries[$kind], $line[2], 'the file says what the screen says');
            $this->assertMatchesRegularExpression('/^[^a-z_]+$/i', $line[1]);
            $this->assertMatchesRegularExpression('/^[^a-z_]+$/i', $line[7]);
        }
    }

    /** Every figure here is the base commit's: the fourth decimal stays in the books and two are shown. */
    public function test_a_statement_in_riyals_says_what_it_said(): void
    {
        $this->earn('SAR', ...self::A_SALE_IN_RIYALS);
        $this->earn('SAR', 98.4, 7.38);

        ['summary' => $summary, 'entries' => $entries] = $this->statement();

        $this->assertSame(['currency', 'range', 'buckets', 'withdrawable'], array_keys($summary));
        $this->assertEquals('SAR', $summary['currency']);
        $this->assertEquals(['entries' => 4, 'credits' => 198.95, 'debits' => 14.92, 'net' => 184.03], $summary['range']);
        $this->assertEquals(['pending' => 184.03, 'available' => 0, 'reserved' => 0, 'paid' => 0, 'balance' => 184.03], $summary['buckets']);
        $this->assertEquals([184.03, 191.41, 93.01, 100.55], array_column($entries, 'balance_after'));
        $this->assertArrayNotHasKey('currency_code', $entries[0], 'a line of an account in one currency says no more than it did');
    }

    public function test_an_entry_that_names_no_currency_is_the_stores_own_money(): void
    {
        $this->earn('SAR', 100, 10);
        $this->earn('SAR', 50, 5);
        DB::table('vendor_ledger_entries')->where('reference_id', '1')->update(['currency' => null]);

        $summary = $this->statement()['summary'];

        $this->assertSame('SAR', $summary['currency'], 'an old entry does not become a currency of its own');
        $this->assertEquals(135, $summary['range']['net']);
    }

    /**
     * The ledger once labelled its entries with the money the customer was browsing in, over an amount in the store's own. The commission of the sale names
     * the store's, and a seller who has none in dinars holds no dinars.
     */
    public function test_an_old_label_over_riyals_is_read_as_the_riyals_they_are(): void
    {
        $this->earn('SAR', ...self::A_SALE_IN_RIYALS);
        DB::table('vendor_ledger_entries')->update(['currency' => 'KWD']);

        ['summary' => $summary, 'entries' => $entries] = $this->statement();

        $this->assertSame('SAR', $summary['currency']);
        $this->assertEquals(['entries' => 2, 'credits' => 100.55, 'debits' => 7.54, 'net' => 93.01], $summary['range']);
        $this->assertEquals(93.01, $summary['buckets']['balance']);
        $this->assertEquals([93.01, 100.55], array_column($entries, 'balance_after'));
    }

    /**
     * Such labels stand on the older entries only, beside riyals that say so. Looked at by the month, the account was refused its totals for holding two
     * currencies, while the payout page beside it said how many riyals there were.
     */
    public function test_riyals_under_an_old_label_do_not_make_the_account_two(): void
    {
        $this->earn('SAR', 100, 10);
        DB::table('vendor_ledger_entries')->update(['currency' => 'USD']);
        Carbon::setTestNow(Carbon::parse(self::TODAY)->addDay());
        $this->earn('SAR', 200, 20);
        DB::table('vendor_ledger_entries')->update(['status' => VendorLedgerEntry::STATUS_AVAILABLE]);

        ['summary' => $ofTheDay, 'entries' => $entries] = $this->statement('?from=2027-03-16');

        $this->assertSame(['currency', 'range', 'buckets', 'withdrawable'], array_keys($ofTheDay));
        $this->assertSame('SAR', $ofTheDay['currency']);
        $this->assertEquals(['entries' => 2, 'credits' => 200, 'debits' => 20, 'net' => 180], $ofTheDay['range']);
        $this->assertEquals(270, $ofTheDay['withdrawable']);
        $this->assertEquals([270, 290], array_column($entries, 'balance_after'));
        $this->assertEquals(['entries' => 4, 'credits' => 300, 'debits' => 30, 'net' => 270], $this->statement()['summary']['range']);
        $this->assertEveryScreenOfTheAppSays(270);
    }

    /** The other way about: a payout of dinars that was written in riyals, as every payout was. */
    public function test_a_payout_of_before_is_a_line_of_the_dinars_it_was_drawn_on(): void
    {
        $this->earn('KWD', ...self::SALES_IN_DINARS[0]);
        DB::table('vendor_ledger_entries')->update(['status' => VendorLedgerEntry::STATUS_AVAILABLE]);
        app(VendorLedger::class)->record(
            sellerId: self::SELLER,
            entryType: VendorLedgerEntry::TYPE_PAYOUT,
            debit: 5,
            status: VendorLedgerEntry::STATUS_RESERVED,
            referenceType: 'payout_reserve',
            referenceId: 1,
            currency: 'SAR',
        );

        ['summary' => $summary, 'entries' => $entries] = $this->statement('?limit=1');

        $this->assertSame('KWD', $summary['currency']);
        $this->assertEquals(['entries' => 3, 'credits' => 12.22, 'debits' => 5.917, 'net' => 6.303], $summary['range']);
        $this->assertEquals([5, 6.303], [$entries[0]['debit'], $entries[0]['balance_after']]);
        $this->assertArrayNotHasKey('currency_code', $entries[0]);
        $this->assertEveryScreenOfTheAppSays(6.303);
    }

    public function test_a_shop_with_nothing_on_its_account_has_a_statement_of_zeros(): void
    {
        $summary = $this->statement()['summary'];

        $this->assertSame('SAR', $summary['currency']);
        $this->assertEquals(['entries' => 0, 'credits' => 0, 'debits' => 0, 'net' => 0], $summary['range']);
        $this->assertEquals(0, $summary['withdrawable']);
    }

    public function test_an_account_of_riyals_and_dinars_is_given_in_each_and_added_in_neither(): void
    {
        $this->earn('SAR', ...self::A_SALE_IN_RIYALS);
        $this->earn('KWD', ...self::SALES_IN_DINARS[0]);

        $summary = $this->statement()['summary'];

        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $summary['totals_refused_because']);
        $this->assertNull($summary['currency']);
        $this->assertNull($summary['buckets']);
        $this->assertNull($summary['withdrawable']);
        $this->assertSame(['entries' => 4, 'credits' => null, 'debits' => null, 'net' => null], $summary['range'], 'four entries are four whatever they are in');
        $this->assertEquals([
            ['currency_code' => 'KWD', 'entries' => 2, 'credits' => 12.22, 'debits' => 0.917, 'net' => 11.303],
            ['currency_code' => 'SAR', 'entries' => 2, 'credits' => 100.55, 'debits' => 7.54, 'net' => 93.01],
        ], $this->byCode($summary['range_by_currency']));
        $this->assertEquals([
            ['currency_code' => 'KWD', 'pending' => 11.303, 'available' => 0, 'reserved' => 0, 'paid' => 0, 'balance' => 11.303, 'withdrawable' => 0],
            ['currency_code' => 'SAR', 'pending' => 93.01, 'available' => 0, 'reserved' => 0, 'paid' => 0, 'balance' => 93.01, 'withdrawable' => 0],
        ], $this->byCode($summary['buckets_by_currency']));
    }

    /** The recorded balance ran over both: 93.0087 riyals and 12.220 dinars were "105.23". */
    public function test_each_line_of_such_an_account_leaves_a_balance_of_its_own_currency(): void
    {
        $this->earn('SAR', ...self::A_SALE_IN_RIYALS);
        $this->earn('KWD', ...self::SALES_IN_DINARS[0]);
        $this->earn('SAR', 98.4, 7.38);

        $told = array_map(
            static fn (array $entry): array => [$entry['currency_code'], $entry['balance_after']],
            array_reverse($this->statement()['entries']),
        );

        $this->assertEquals([['SAR', 100.55], ['SAR', 93.01], ['KWD', 12.22], ['KWD', 11.303], ['SAR', 191.41], ['SAR', 184.03]], $told);
    }

    /** One line a page: what is on the other pages is still in the balance. */
    public function test_that_balance_counts_the_lines_the_page_and_the_filter_leave_out(): void
    {
        $this->earn('SAR', ...self::A_SALE_IN_RIYALS);
        $this->earn('KWD', ...self::SALES_IN_DINARS[0]);
        $this->earn('KWD', ...self::SALES_IN_DINARS[1]);

        $newest = $this->statement('?limit=1')['entries'];
        $commissions = $this->statement('?entry_type=commission_charge')['entries'];

        $this->assertEquals([['KWD', 17.783]], [[$newest[0]['currency_code'], $newest[0]['balance_after']]], '11.303 and 7.005 less 0.525');
        $this->assertEquals([17.783, 11.303, 93.01], array_column($commissions, 'balance_after'));
    }

    /** @return iterable<string, array{string, int}> */
    public static function filtersThatLeaveOneCurrencyOrNone(): iterable
    {
        yield 'a day on which only dinars were earned' => ['?from=2027-03-16', 2];
        yield 'a day on which nothing was' => ['?from=2027-04-01', 0];
        yield 'a kind of entry the account has none of' => ['?entry_type=refund', 0];
    }

    /** The balances are the whole account's whatever is being looked at, so a narrower look does not make one number of them again. */
    #[DataProvider('filtersThatLeaveOneCurrencyOrNone')]
    public function test_a_filter_does_not_make_one_currency_of_two(string $filter, int $entries): void
    {
        $this->earn('SAR', ...self::A_SALE_IN_RIYALS);
        Carbon::setTestNow(Carbon::parse(self::TODAY)->addDay());
        $this->earn('KWD', ...self::SALES_IN_DINARS[0]);

        $summary = $this->statement($filter)['summary'];

        $this->assertNull($summary['buckets'], 'riyals and dinars are no balance on any day');
        $this->assertSame($entries, $summary['range']['entries']);
        $this->assertSame(['KWD', 'SAR'], array_column($this->byCode($summary['buckets_by_currency']), 'currency_code'));
        $this->assertEquals(0, $this->byCode($summary['range_by_currency'])[1]['net'], 'the riyals of the day are none, which is a figure');
    }

    public function test_the_file_of_the_statement_holds_the_same_figures(): void
    {
        $this->earn('KWD', ...self::SALES_IN_DINARS[0]);

        [$header, $charge, $earning] = $this->file();

        $this->assertCount(10, $header, 'an account in one currency exports the ten columns it always did');
        $this->assertSame(['12.220', '0.000', '12.220'], array_slice($earning, 4, 3));
        $this->assertSame(['0.000', '0.917', '11.303'], array_slice($charge, 4, 3));
    }

    public function test_the_file_of_an_account_in_two_currencies_says_which_each_line_is_in(): void
    {
        $this->earn('SAR', ...self::A_SALE_IN_RIYALS);
        $this->earn('KWD', ...self::SALES_IN_DINARS[0]);

        [$header, $chargeInDinars, $earningInDinars, $chargeInRiyals] = $this->file();

        $this->assertCount(11, $header);
        $this->assertSame(['0.000', '0.917', '11.303', 'KWD'], [...array_slice($chargeInDinars, 4, 3), $chargeInDinars[10]]);
        $this->assertSame(['12.220', '0.000', '12.220', 'KWD'], [...array_slice($earningInDinars, 4, 3), $earningInDinars[10]]);
        $this->assertSame(['0.00', '7.54', '93.01', 'SAR'], [...array_slice($chargeInRiyals, 4, 3), $chargeInRiyals[10]]);
    }

    /** One sale as the checkout leaves it: the record of its commission, and the earning and the charge as the ledger writes them. */
    private function earn(string $currency, float $sale, float $commission): void
    {
        $line = ++$this->lines;
        $this->recordTheCommissionOf(self::SELLER, orderId: $line, orderLine: $line, currency: $currency, sale: $sale, commission: $commission);

        foreach ([[VendorLedgerEntry::TYPE_ORDER_EARNING, $sale, 0.0], [VendorLedgerEntry::TYPE_COMMISSION_CHARGE, 0.0, $commission]] as [$type, $credit, $debit]) {
            app(VendorLedger::class)->record(
                sellerId: self::SELLER,
                entryType: $type,
                credit: $credit,
                debit: $debit,
                referenceType: 'order_details',
                referenceId: $line,
                description: 'Sale ' . $line,
                currency: $currency,
            );
        }
    }

    /** @return array<string, mixed> */
    private function statement(string $query = ''): array
    {
        return $this->sellerApi('get', 'seller-center/statement' . $query)->assertOk()->json();
    }

    /** The payout screen, the overview and the briefing read the account the statement reads. */
    private function assertEveryScreenOfTheAppSays(float $withdrawable): void
    {
        $this->createThePayoutRequestsTable();
        $this->giveOrdersTheColumnsItsWritersWrite();

        $this->assertEquals($withdrawable, $this->sellerApi('get', 'seller-center/payouts')->assertOk()->json('withdrawable'));
        $this->assertEquals($withdrawable, $this->sellerApi('get', 'seller-center/overview')->assertOk()->json('finance.withdrawable'));
        $this->assertEquals($withdrawable, $this->sellerApi('get', 'seller-center/control-tower/briefing')->assertOk()->json('balance.withdrawable'));
    }

    /** @return list<list<string>> the lines of the exported file, its header first */
    private function file(): array
    {
        $export = $this->sellerApi('get', 'seller-center/statement/export')->assertOk()->streamedContent();

        return array_map(static fn (string $line): array => str_getcsv($line), explode("\n", trim($export)));
    }

    /**
     * @param list<array<string, mixed>> $figures
     * @return list<array<string, mixed>>
     */
    private function byCode(array $figures): array
    {
        return array_values(collect($figures)->sortBy('currency_code')->all());
    }
}
