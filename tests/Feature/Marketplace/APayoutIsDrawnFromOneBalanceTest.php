<?php

namespace Tests\Feature\Marketplace;

use App\Models\ApprovalRequest;
use App\Models\LegalEntity;
use App\Models\VendorLedgerEntry;
use App\Models\VendorPayoutRequest;
use App\Services\ApprovalEngine;
use App\Services\Marketplace\LedgerChainFindings;
use App\Services\Marketplace\PayoutService;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\WritesSellerLedger;
use Tests\TestCase;

/**
 * With the chains of a seller's ledger told apart, a payout takes the money of ONE company in ONE currency (E-17.2, e:415).
 *
 * The switch was a gate nobody could open: a payout read what a seller could draw as one sum, in which dinars stood beside riyals, and wrote its reservation
 * into the riyals. The company whose balance paid went on advertising the money, and the other went below nothing.
 */
class APayoutIsDrawnFromOneBalanceTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use WritesSellerLedger;

    private const MIGRATION = 'migrations/2027_03_14_100000_add_legal_entity_to_settlements_and_payouts.php';

    private int $saudi;

    private int $kuwaiti;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fakeExcept([CacheFlushed::class]);
        Schema::dropIfExists('legal_entities');
        $this->buildSellerLedgerWorld();
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        $this->runCompanyMigrations();
        (require database_path(self::MIGRATION))->up();
        DB::table('currencies')->insert(['name' => 'Kuwaiti dinar', 'symbol' => 'KD', 'code' => 'KWD', 'exchange_rate' => 0.082]);
        config(['gcc.storefronts.countries.KW.active' => true]);
        $this->turnSellingCompaniesOn();
        $this->saudi = $this->company('SA', 'Lavkoo Riyadh');
        $this->kuwaiti = $this->company('KW', 'Lavkoo Kuwait');
        app(LegalEntityRegistry::class)->flush();
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('legal_entities');
        $this->tearDownSellerLedgerWorld();

        parent::tearDown();
    }

    public function test_a_seller_of_one_balance_is_asked_nothing(): void
    {
        $this->sold(400, 'SAR', $this->saudi);

        $answer = $this->payouts()->requestPayout(sellerId: self::SELLER, amount: 300);

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame(['SAR', $this->saudi], [$answer['request']->currency, (int) $answer['request']->legal_entity_id]);
        $this->assertSame(['SAR-' . $this->saudi => 100.0], $this->withdrawableOfEach());
    }

    /** What was sold before companies were registered was sold by the store that was there. */
    public function test_the_history_that_names_no_company_is_the_default_stores(): void
    {
        $this->sold(100, 'SAR', null);
        $this->sold(50, 'SAR', $this->saudi);
        $this->withoutACurrency($this->sold(25, 'SAR', null));

        $this->assertSame(['SAR-' . $this->saudi => 175.0], $this->withdrawableOfEach());
        $this->assertTrue($this->payouts()->requestPayout(sellerId: self::SELLER, amount: 175)['ok'], 'and it is paid out in one piece');
    }

    public function test_a_seller_of_two_balances_says_which(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);

        $this->assertSame(
            ['ok' => false, 'reason' => 'choose_the_balance_to_be_paid_from'],
            $this->payouts()->requestPayout(sellerId: self::SELLER, amount: 5),
        );
        $this->assertSame(
            ['ok' => false, 'reason' => 'choose_the_balance_to_be_paid_from'],
            $this->payouts()->requestPayout(sellerId: self::SELLER, amount: 5, account: 'SAR-' . $this->kuwaiti),
        );
        $this->assertSame([
            ['key' => 'KWD-' . $this->kuwaiti, 'currency' => 'KWD', 'company' => 'Lavkoo Kuwait', 'market' => 'KW', 'withdrawable' => 12.345],
            ['key' => 'SAR-' . $this->saudi, 'currency' => 'SAR', 'company' => 'Lavkoo Riyadh', 'market' => 'SA', 'withdrawable' => 400.0],
        ], array_values($this->payouts()->accountsOf(sellerId: self::SELLER)));

        $dinars = $this->draw(5, 'KWD-' . $this->kuwaiti);

        $this->assertSame(['KWD', 5.0, $this->kuwaiti], [$dinars->currency, (float) $dinars->amount, (int) $dinars->legal_entity_id]);
        $this->assertSame(['KWD-' . $this->kuwaiti => 7.345, 'SAR-' . $this->saudi => 400.0], $this->withdrawableOfEach());
    }

    /** 400 riyals are no reason to be sent twenty dinars. */
    public function test_a_balance_gives_no_more_than_it_holds(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);

        $this->assertSame(
            ['ok' => false, 'reason' => 'amount_exceeds_available_balance'],
            $this->payouts()->requestPayout(sellerId: self::SELLER, amount: 12.346, account: 'KWD-' . $this->kuwaiti),
        );
        $this->assertSame(0, VendorPayoutRequest::query()->count());
    }

    /** Two companies may owe in one currency, and the money of one is not the other's to send. */
    public function test_one_currency_owed_by_two_companies_is_two_balances(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(60, 'SAR', $this->kuwaiti);

        $this->assertFalse($this->payouts()->requestPayout(sellerId: self::SELLER, amount: 61, account: 'SAR-' . $this->kuwaiti)['ok']);
        $this->draw(60, 'SAR-' . $this->kuwaiti);
        $this->assertSame(['SAR-' . $this->saudi => 400.0, 'SAR-' . $this->kuwaiti => 0.0], $this->withdrawableOfEach());
    }

    /** @return iterable<string, array{string}> */
    public static function waysMoneyComesBack(): iterable
    {
        yield 'the request is refused' => ['refused'];
        yield 'the bank returns the transfer' => ['returned'];
    }

    #[DataProvider('waysMoneyComesBack')]
    public function test_what_comes_back_comes_back_to_the_balance_it_left(string $how): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $payout = $this->draw(5, 'KWD-' . $this->kuwaiti);

        $how === 'refused'
            ? $this->payouts()->releaseReservation(request: $payout, toStatus: VendorPayoutRequest::STATUS_REJECTED)
            : $this->sendAndReturn($payout);

        $this->assertSame(['KWD-' . $this->kuwaiti => 12.345, 'SAR-' . $this->saudi => 400.0], $this->withdrawableOfEach());
        $back = VendorLedgerEntry::query()->orderByDesc('id')->first();
        $this->assertSame(['KWD', $this->kuwaiti, 12.345], [$back->currency, (int) $back->legal_entity_id, (float) $back->balance_after]);
    }

    public function test_a_payout_sent_again_is_drawn_from_the_same_balance_to_the_same_account_of_the_seller(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $payout = $this->draw(5, 'KWD-' . $this->kuwaiti, details: ['iban' => 'of the shop']);
        $this->sendAndReturn($payout);

        $again = $this->payouts()->reissue($payout->fresh());

        $this->assertTrue($again['ok'], json_encode($again));
        $this->assertSame(['KWD', $this->kuwaiti, ['iban' => 'of the shop']], [$again['request']->currency, (int) $again['request']->legal_entity_id, $again['request']->method_details]);
        $this->assertSame(['KWD-' . $this->kuwaiti => 7.345, 'SAR-' . $this->saudi => 400.0], $this->withdrawableOfEach());
    }

    /** The line is an amount of riyals. Dinars of any amount are asked about, because twenty of them may be more than it and nobody has said how many are. */
    public function test_a_payout_in_another_currency_is_not_under_a_line_drawn_in_riyals(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->storeSetting('payout_minimum_amount', '100');

        $this->assertSame(100.0, $this->payouts()->smallestPayout(sellerId: self::SELLER, account: 'SAR-' . $this->saudi));
        $this->assertSame(0.001, $this->payouts()->smallestPayout(sellerId: self::SELLER, account: 'KWD-' . $this->kuwaiti));
    }

    public function test_a_second_person_is_asked_about_a_payout_the_line_says_nothing_of(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $asked = [];
        $this->mock(ApprovalEngine::class)->shouldReceive('open')->andReturnUsing(static function (string $workflow, VendorPayoutRequest $payout, float $amount) use (&$asked): ApprovalRequest {
            $asked[] = [$payout->currency, $amount];

            return new ApprovalRequest();
        });
        $riyals = $this->draw(300, 'SAR-' . $this->saudi);
        $dinars = $this->draw(5, 'KWD-' . $this->kuwaiti);

        $this->payouts()->openApprovalIfLarge($riyals, threshold: 0);
        $this->payouts()->openApprovalIfLarge($dinars, threshold: 0);
        $this->assertSame([], $asked, 'with no line set nobody is asked, as before');

        $this->payouts()->openApprovalIfLarge($riyals, threshold: 301);
        $this->payouts()->openApprovalIfLarge($dinars, threshold: 301);
        $this->assertSame([['KWD', 5.0]], $asked);

        $this->payouts()->openApprovalIfLarge($riyals, threshold: 300);
        $this->assertSame([['KWD', 5.0], ['SAR', 300.0]], $asked);
    }

    /** The ledger once wrote the currency the customer was browsing in over an amount in riyals: read as dinars it would be twelve times what is owed. */
    public function test_books_that_name_a_currency_the_shop_never_sold_in_are_paid_by_nobody_until_a_person_has_read_them(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->earning(100, 'KWD', ['legalEntityId' => $this->saudi]);

        $this->assertSame(
            ['ok' => false, 'reason' => 'the_platform_has_to_check_this_account_before_it_can_be_paid_out'],
            $this->payouts()->requestPayout(sellerId: self::SELLER, amount: 5, account: 'KWD-' . $this->saudi),
        );
        $this->assertSame([['seller' => self::SELLER, 'currencies' => 'KWD']], app(LedgerChainFindings::class)->sellersNamedInError());

        config(['gcc.ledgers.keyed_by_entity_and_currency' => false]);
        $this->assertTrue($this->payouts()->requestPayout(sellerId: self::SELLER, amount: 5)['ok'], 'the way it is as shipped');
    }

    public function test_the_old_withdrawal_is_closed_only_to_somebody_who_has_two_balances(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->assertNull($this->payouts()->whyTheOldWithdrawalIsClosed(sellerId: self::SELLER));

        $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->assertSame(
            translate('this_account_holds_more_than_one_balance_so_ask_for_a_payout_from_one_of_them'),
            $this->payouts()->whyTheOldWithdrawalIsClosed(sellerId: self::SELLER),
        );

        config(['gcc.ledgers.keyed_by_entity_and_currency' => false]);
        $this->assertNull($this->payouts()->whyTheOldWithdrawalIsClosed(sellerId: self::SELLER), 'the way it is as shipped');
        $this->assertSame([], $this->payouts()->accountsOf(sellerId: self::SELLER));
    }

    public function test_the_command_lists_what_stands_in_the_wrong_chain_and_writes_nothing(): void
    {
        $this->sold(400, 'SAR', $this->saudi);
        $this->artisan('gcc:ledger:chains')->assertExitCode(0);

        $line = $this->sold(12.345, 'KWD', $this->kuwaiti);
        $this->ledgerEntry(['entryType' => VendorLedgerEntry::TYPE_REFUND, 'debit' => 3.0, 'referenceType' => 'refund_order_details', 'referenceId' => $line->reference_id, 'currency' => 'SAR', 'legalEntityId' => $this->saudi]);
        $this->sold(2.0, 'KWD', null);
        $before = DB::table('vendor_ledger_entries')->orderBy('id')->get()->all();

        $findings = app(LedgerChainFindings::class);
        $this->assertSame(
            [['SAR-' . $this->saudi, 'KWD-' . $this->kuwaiti]],
            array_map(static fn (array $row): array => [$row['says'], $row['earning_says']], $findings->returnsApartFromTheirEarning()),
        );
        $this->assertSame([['seller' => self::SELLER, 'currency' => 'KWD', 'entries' => 1, 'amount' => 2.0]], $findings->entriesOfNoCompany());
        $this->artisan('gcc:ledger:chains')->expectsOutputToContain('Nothing was written')->assertExitCode(1);
        $this->assertEquals($before, DB::table('vendor_ledger_entries')->orderBy('id')->get()->all());
    }

    public function test_the_migration_adds_its_columns_once_and_does_not_forget_whose_money_a_payout_was(): void
    {
        (require database_path(self::MIGRATION))->up();
        $this->assertTrue(Schema::hasColumn('vendor_payout_requests', 'legal_entity_id'));

        (require database_path(self::MIGRATION))->down();
        $this->assertFalse(Schema::hasColumn('vendor_payout_requests', 'legal_entity_id'));

        $this->sold(400, 'SAR', $this->saudi);
        $this->assertTrue($this->payouts()->requestPayout(sellerId: self::SELLER, amount: 10)['ok'], 'before the migration a payout is still asked for');

        (require database_path(self::MIGRATION))->up();
        $this->payouts()->requestPayout(sellerId: self::SELLER, amount: 10);

        $this->expectException(RuntimeException::class);
        (require database_path(self::MIGRATION))->down();
    }

    private function payouts(): PayoutService
    {
        return app(PayoutService::class);
    }

    private function company(string $country, string $name): int
    {
        return (int) LegalEntity::create(['country' => $country, 'legal_name' => $name . ' Trading Co.', 'trade_name' => $name, 'status' => true])->id;
    }

    /** What a sale leaves on the ledger, and the commission recorded beside it, which is what says that the shop sells in this currency. */
    private function sold(float $amount, string $currency, ?int $company): VendorLedgerEntry
    {
        $entry = $this->earning($amount, $currency, ['legalEntityId' => $company]);
        $this->recordTheCommissionOf(self::SELLER, orderId: $entry->id, orderLine: (int) $entry->reference_id, currency: $currency, sale: $amount, commission: 0);

        return $entry;
    }

    private function draw(float $amount, string $account, array $details = []): VendorPayoutRequest
    {
        $answer = $this->payouts()->requestPayout(sellerId: self::SELLER, amount: $amount, methodDetails: $details, account: $account);
        $this->assertTrue($answer['ok'], json_encode($answer));

        return $answer['request'];
    }

    private function sendAndReturn(VendorPayoutRequest $payout): void
    {
        $this->assertTrue($this->payouts()->review(request: $payout, approve: true, reviewer: 5));
        $this->assertTrue($this->payouts()->markPaid(request: $payout));
        $this->assertTrue($this->payouts()->markFailed($payout, 'the bank returned it'));
    }

    /** @return array<string, float> */
    private function withdrawableOfEach(): array
    {
        return array_map(static fn (array $account): float => $account['withdrawable'], $this->payouts()->accountsOf(sellerId: self::SELLER));
    }
}
