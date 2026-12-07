<?php

namespace Tests\Feature\Security;

use App\Events\AddFundToWalletEvent;
use App\Exceptions\AuditLineNotWrittenException;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Enums\Wallet\MarketBalanceKind;
use App\Models\Admin;
use App\Services\AuditLogger;
use App\Services\Wallet\CustomerMarketBalances;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsLedgerWorld;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An administrator putting money into a customer's wallet by hand leaves a line saying so (G-14, fourth criterion).
 *
 * The LEDGER always had this movement: `CustomerWalletWriter` writes the `wallet_transactions` row and E-05 gave it its origin, so the
 * money and the fact that an administrator stands behind it were both recorded. The TRAIL said nothing, so it did not say WHICH
 * administrator credited a customer by hand, what the balance was before and after, or why -- and a hand-made credit is the one money
 * movement on this platform with no customer action, no order and no gateway behind it.
 *
 * The line is written inside the transaction that credits the wallet, so a credit that is rolled back takes its line with it. The market
 * is the one the WALLET ROW itself names, because the row is where the platform already settled which market a movement belongs to, and a
 * panel request is bound to no storefront on purpose.
 *
 * Whether a line that cannot be written may STOP the credit is the operator's, and it ships as it is today.
 */
class AHandMadeWalletCreditRecordsItselfTest extends TestCase
{
    use BuildsAuditLogTable;
    use BuildsLedgerWorld;
    use BuildsMarketAccountSchema;
    use RestoresLanguageFiles;

    private const ROUTE = 'admin.customer.wallet.add-fund';

    private const CUSTOMER = 1;

    private const OPENING_BALANCE = 50.0;

    private const CREDIT = 25.0;

    private const ACCOUNT_OPENING = 10.0;

    private const CREDITING_ADMIN = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildLedgerWorld();
        $this->ledgerCustomer(id: self::CUSTOMER, wallet: self::OPENING_BALANCE);
        Event::fake([AddFundToWalletEvent::class]);
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildTheTrail();
    }

    protected function tearDown(): void
    {
        $this->dropLedgerWorld();
        $this->restoreLanguageFiles();
        AuditLogger::forget();

        parent::tearDown();
    }

    /** The trail in the shape the platform has it, and then the migration that teaches it which market a line concerns. */
    private function buildTheTrail(): void
    {
        $this->buildAuditLogTable();
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        DB::table('audit_logs')->delete();
        AuditLogger::forget();
    }

    private function signInAsTheCreditingAdmin(): void
    {
        $this->actingAs((new Admin())->forceFill(['id' => self::CREDITING_ADMIN, 'name' => 'The wallets desk']), 'admin');
    }

    /** @param array<string, mixed> $input */
    private function credit(array $input = []): void
    {
        $this->postJson(route(self::ROUTE), $input + ['customer_id' => self::CUSTOMER, 'amount' => self::CREDIT])
            ->assertOk()
            ->assertJsonPath('message', translate('transaction_successful'));
    }

    /** @return array<string, mixed> */
    private function theCreditsLine(): array
    {
        return (array) DB::table('audit_logs')->where('action', 'customer.wallet_credited_by_hand')->sole();
    }

    public function test_the_line_says_who_was_credited_how_much_and_why(): void
    {
        $this->credit(['reference' => 'goodwill after a late delivery']);

        $line = $this->theCreditsLine();
        $this->assertSame('customer', $line['subject_type']);
        $this->assertSame((string) self::CUSTOMER, $line['subject_id']);

        $context = json_decode((string) $line['context'], true);
        $this->assertSame(self::CREDIT, (float) $context['amount']);
        $this->assertSame('goodwill after a late delivery', $context['reference']);
        $this->assertSame(
            DB::table('wallet_transactions')->orderByDesc('id')->value('transaction_id'),
            $context['wallet_transaction_id'],
            'and names the ledger row it is the decision behind',
        );
    }

    public function test_the_line_says_what_the_balance_was_and_what_it_became(): void
    {
        $this->credit();

        $line = $this->theCreditsLine();

        // Cast, because a round figure does not survive the round trip as a float: PHP's `serialize_precision = -1` writes 50.0 as `50`
        // and the trail stores these as JSON. What the line has to carry is the two figures, not the PHP type they were handed as.
        $this->assertSame(self::OPENING_BALANCE, (float) json_decode((string) $line['before'], true)['wallet_balance']);
        $this->assertSame(self::OPENING_BALANCE + self::CREDIT, (float) json_decode((string) $line['after'], true)['wallet_balance']);
    }

    public function test_the_line_names_the_administrator_who_credited(): void
    {
        $this->signInAsTheCreditingAdmin();

        $this->credit();

        $line = $this->theCreditsLine();
        $this->assertSame('admin', $line['actor_type']);
        $this->assertSame(self::CREDITING_ADMIN, (int) $line['actor_id']);
    }

    /**
     * The market of the credit, which the line and the wallet row take from the same place: the storefront being served.
     *
     * That is why the call passes no `country` of its own, unlike every other required line -- see `recordTheCredit()`'s own note.
     */
    public function test_the_line_is_filed_under_the_market_being_served(): void
    {
        $this->switchMarketsOn();

        $this->servedFrom('KW', fn () => $this->credit());

        $this->assertSame('KW', $this->theCreditsLine()['storefront_country']);
        $this->assertSame('KW', DB::table('wallet_transactions')->orderByDesc('id')->value('storefront_country'), 'and the row says the same');
    }

    /**
     * The two figures are the ones of the ACCOUNT the credit was written to, for a market that keeps its own (E-01).
     *
     * Kuwait reading and writing its own account is the state `MarketBalanceAuthority` describes. The one `users` column goes on recording
     * every movement whatever the market does, so a line that read the column would print the platform's running total -- here 75 -- for a
     * credit that took a Kuwaiti account from 10 to 35. The line has to say what a reader of Kuwait's statement will see.
     */
    public function test_the_balance_on_the_line_is_the_one_of_the_account_the_credit_was_written_to(): void
    {
        $this->kuwaitKeepsItsOwnAccount(opening: self::ACCOUNT_OPENING);

        $this->servedFrom('KW', fn () => $this->credit());

        $line = $this->theCreditsLine();
        $this->assertSame(self::ACCOUNT_OPENING, (float) json_decode((string) $line['before'], true)['wallet_balance']);
        $this->assertSame(self::ACCOUNT_OPENING + self::CREDIT, (float) json_decode((string) $line['after'], true)['wallet_balance']);
        $this->assertSame(self::ACCOUNT_OPENING + self::CREDIT, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 'and the account itself says the same');
        $this->assertSame(
            self::OPENING_BALANCE + self::CREDIT,
            (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'),
            'the one column still records the movement, and it is not the figure the line carries',
        );
    }

    /**
     * An installation whose ledger has no attribution column at all, which is today's platform: the line names no market, and the credit
     * is written exactly as it is written now.
     */
    public function test_with_the_ledgers_attribution_columns_absent_the_line_names_no_market(): void
    {
        $this->buildLedgerWorld(attributed: false);
        $this->ledgerCustomer(id: self::CUSTOMER, wallet: self::OPENING_BALANCE);
        $this->buildTheTrail();

        $this->credit();

        $this->assertNull($this->theCreditsLine()['storefront_country']);
        $this->assertSame(self::OPENING_BALANCE + self::CREDIT, (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'));
    }

    /** A credit the writer refuses -- here because the wallet is switched off -- moves no money, so it records nothing. */
    public function test_a_credit_the_writer_refuses_writes_no_line(): void
    {
        DB::table('business_settings')->where('type', 'wallet_status')->update(['value' => '0']);

        $this->postJson(route(self::ROUTE), ['customer_id' => self::CUSTOMER, 'amount' => self::CREDIT])
            ->assertOk()
            ->assertJsonPath('errors.message', translate('failed_to_create_transaction'));

        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    /** As it ships: a trail that cannot be written is a missing note and the customer still has the money. */
    public function test_with_the_switch_off_a_line_that_cannot_be_written_leaves_the_credit_standing(): void
    {
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $this->credit();

            $this->assertSame(self::OPENING_BALANCE + self::CREDIT, (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'));
            $this->assertSame(1, DB::table('wallet_transactions')->count());
        } finally {
            $this->buildTheTrail();
        }
    }

    /** With the switch on, the same host refuses the credit instead, and the balance is as it was. */
    public function test_with_the_switch_on_a_line_that_cannot_be_written_takes_the_credit_back(): void
    {
        config()->set('gcc.staff.sensitive_actions.money_required', true);
        // The refusal is the screen's own failure and reaches the operator as one, so the handler that would turn it into a 500 is out of
        // the way here: what this case is about is that the money went back, and that the failure says which line could not be written.
        $this->withoutExceptionHandling();
        Schema::drop('audit_logs');
        AuditLogger::forget();

        try {
            $refused = null;

            try {
                $this->postJson(route(self::ROUTE), ['customer_id' => self::CUSTOMER, 'amount' => self::CREDIT]);
            } catch (AuditLineNotWrittenException $thrown) {
                $refused = $thrown;
            }

            $this->assertInstanceOf(AuditLineNotWrittenException::class, $refused, 'the credit is refused rather than made untraceably');
            $this->assertStringContainsString('customer.wallet_credited_by_hand', $refused->getMessage());
            $this->assertSame(self::OPENING_BALANCE, (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'), 'no money moved');
            $this->assertSame(0, DB::table('wallet_transactions')->count(), 'and no ledger row was left behind');
        } finally {
            $this->buildTheTrail();
        }
    }

    /**
     * Kuwait switched over to its own wallet account, with the account opened the way the backfill opens one.
     *
     * An account has to be open before the write: `MarketBalanceAuthority` moves an account that exists and never opens one from inside
     * the writer's transaction, which is the rule `MarketAccountRepository::open` sets out, so a credit into a market with no account is
     * refused rather than written.
     */
    private function kuwaitKeepsItsOwnAccount(float $opening): void
    {
        $this->switchMarketsOn(currency: true);
        $this->runMarketAccountMigration();
        config([
            'gcc.storefronts.market_accounts.enabled' => true,
            'gcc.storefronts.market_accounts.writes_for' => ['KW'],
            // Rule 1: a market reads its own account before it writes to it, so the two lists are set together.
            'gcc.storefronts.market_accounts.answers_for' => ['KW'],
        ]);

        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'KW', amount: $opening);
    }
}
