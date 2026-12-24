<?php

namespace Tests\Feature\Payments;

use App\Services\Monitoring\Panels\PaymentsPanel;
use App\Services\Payments\AuctionCommissionRegister;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Auction\app\Events\AuctionCommissionPaymentVerifiedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\StandsInForTheAuctionAddon;
use Tests\TestCase;

/**
 * The commission of an auction product is credited to the platform once (axis-e:305, E-12).
 *
 * The two records of a commission are `updateOrCreate`, so a payment reported twice left one of each; the credit beside them had nothing of the kind and was
 * added again each time. A second PAYMENT is another matter: its owner paid twice, and that money has to be seen and paid back. The hooks are the real ones,
 * over stand-ins for the classes of the add-on, which is not in this repository.
 */
class TheCommissionOfAnAuctionIsTakenOnceTest extends TestCase
{
    use StandsInForTheAuctionAddon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheAuctionTables();
        $this->receiptsMigration()->up();
        $this->publishTheAuctionAddon();
        Event::fake([AuctionCommissionPaymentVerifiedEvent::class]);
    }

    protected function tearDown(): void
    {
        $this->withdrawTheAuctionAddon();
        $this->dropTheAuctionTables();

        parent::tearDown();
    }

    public function test_the_first_payment_is_the_commission(): void
    {
        $product = $this->anAuctionProduct();
        $payment = $this->aPaymentOfTheCommission($product, 'ref-1');

        auction_cod_commission_success($payment);

        $this->assertSame(112.5, $this->commissionEarned());
        $this->assertSame([['paid', 'ref-1', 12.5]], $this->records('auction_transactions'));
        $this->assertSame([['paid', 'ref-1', 12.5]], $this->records('auction_commission_payments'));
        $this->assertTrue($this->isGiven($product));
        $this->assertSame([['settled', $payment->id, $product]], $this->receipts());
        Event::assertDispatchedTimes(AuctionCommissionPaymentVerifiedEvent::class, 1);
    }

    public function test_the_same_payment_reported_again_moves_nothing(): void
    {
        $product = $this->anAuctionProduct();
        $payment = $this->aPaymentOfTheCommission($product, 'ref-1');

        auction_cod_commission_success($payment);
        auction_cod_commission_success($payment);
        auction_cod_commission_success($payment);

        $this->assertSame(112.5, $this->commissionEarned());
        $this->assertCount(1, $this->receipts(), 'and it is not money taken twice');
        Event::assertDispatchedTimes(AuctionCommissionPaymentVerifiedEvent::class, 1);
    }

    /** @return array<string, array{string}> who pays the commission, by the hook of their payment */
    public static function hooks(): array
    {
        return ['the owner who is a customer' => ['auction_cod_commission_success'], 'the owner who is a seller' => ['auction_commission_payment_success']];
    }

    #[DataProvider('hooks')]
    public function test_a_second_payment_settles_nothing_and_is_kept_to_be_paid_back(string $hook): void
    {
        $product = $this->anAuctionProduct();
        $first = $this->aPaymentOfTheCommission($product, 'ref-1');
        $second = $this->aPaymentOfTheCommission($product, 'ref-2');
        $hook($first);
        $earned = $this->commissionEarned();

        $hook($second);
        $hook($second);

        $this->assertSame($earned, $this->commissionEarned());
        $this->assertSame([['paid', 'ref-1', 12.5]], $this->records('auction_commission_payments'), 'the record is still the payment that settled it');
        $this->assertSame([['settled', $first->id, $product], ['paid_again', $second->id, null]], $this->receipts());
    }

    public function test_an_administrator_sees_the_payment_that_has_to_be_paid_back(): void
    {
        $product = $this->anAuctionProduct();
        auction_cod_commission_success($this->aPaymentOfTheCommission($product, 'ref-1'));
        $this->assertSame([], $this->finding()['rows'], 'one commission, one payment');

        auction_cod_commission_success($this->aPaymentOfTheCommission($product, 'ref-2'));

        $finding = $this->finding();
        $this->assertSame(['ok', 1], [$finding['state'], $finding['count']]);
        $row = $finding['rows'][0];
        $this->assertSame(['ref-2', 'stripe', 47.0, 'SAR'], [$row['reference'], $row['gateway'], $row['amount'], $row['currency']], 'what was taken, in its own currency');
        $this->assertStringContainsString((string) $product, $row['detail']);
    }

    /** A commission settled before the register was there has no receipt. The reference the add-on recorded with it says which payment it was. */
    public function test_a_commission_given_before_the_register_is_not_credited_again(): void
    {
        $product = $this->anAuctionProduct();
        Schema::drop(AuctionCommissionRegister::TABLE);
        $old = $this->aPaymentOfTheCommission($product, 'ref-old');
        auction_cod_commission_success($old);
        $this->receiptsMigration()->up();

        auction_cod_commission_success($old);
        $this->assertSame([], $this->receipts());

        $other = $this->aPaymentOfTheCommission($product, 'ref-new');
        auction_cod_commission_success($other);
        $this->assertSame([['paid_again', $other->id, null]], $this->receipts());
        $this->assertSame(112.5, $this->commissionEarned());
    }

    public function test_before_the_migration_the_mark_on_the_product_keeps_a_repeat_out(): void
    {
        Schema::drop(AuctionCommissionRegister::TABLE);
        $product = $this->anAuctionProduct();

        auction_cod_commission_success($this->aPaymentOfTheCommission($product, 'ref-1'));
        auction_cod_commission_success($this->aPaymentOfTheCommission($product, 'ref-2'));

        $this->assertSame(112.5, $this->commissionEarned());
        $this->assertSame([['paid', 'ref-1', 12.5]], $this->records('auction_transactions'));
        $this->assertSame('not_supported', $this->finding()['state']);
    }

    public function test_a_try_that_failed_does_not_call_a_paid_commission_denied(): void
    {
        $product = $this->anAuctionProduct();
        $failed = $this->aPaymentOfTheCommission($product, 'ref-0', isPaid: false);

        auction_cod_commission_fail($failed);
        $this->assertSame([['denied', 'ref-0', 12.5]], $this->records('auction_transactions'));

        auction_cod_commission_success($this->aPaymentOfTheCommission($product, 'ref-1'));
        auction_cod_commission_fail($failed);
        $this->assertSame([['paid', 'ref-1', 12.5]], $this->records('auction_transactions'));
    }

    public function test_two_products_are_two_commissions(): void
    {
        foreach (['ref-1', 'ref-2'] as $reference) {
            auction_cod_commission_success($this->aPaymentOfTheCommission($this->anAuctionProduct(), $reference));
        }

        $this->assertSame(125.0, $this->commissionEarned());
        $this->assertSame(['settled', 'settled'], array_column($this->receipts(), 0));
    }

    /** A claim that outlived the work it allowed would answer the gateway's next report with "done", and the commission would be lost. */
    public function test_work_that_fails_leaves_no_claim(): void
    {
        $product = $this->anAuctionProduct();
        $payment = $this->aPaymentOfTheCommission($product, 'ref-1');
        Schema::rename('auction_commission_payments', 'auction_commission_payments_away');

        try {
            auction_cod_commission_success($payment);
            $this->fail('the record of the commission cannot be written');
        } catch (QueryException) {
            $this->assertSame([100.0, [], []], [$this->commissionEarned(), $this->receipts(), $this->records('auction_transactions')]);
        } finally {
            Schema::rename('auction_commission_payments_away', 'auction_commission_payments');
        }

        auction_cod_commission_success($payment);
        $this->assertSame(112.5, $this->commissionEarned());
    }

    public function test_the_table_is_not_taken_away_while_it_holds_a_payment(): void
    {
        auction_cod_commission_success($this->aPaymentOfTheCommission($this->anAuctionProduct(), 'ref-1'));

        try {
            $this->receiptsMigration()->down();
            $this->fail('the only record of the payments was removed');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('commissions that were paid', $refusal->getMessage());
        }

        DB::table(AuctionCommissionRegister::TABLE)->delete();
        $this->receiptsMigration()->down();
        $this->assertFalse(Schema::hasTable(AuctionCommissionRegister::TABLE));
    }

    private function commissionEarned(): float
    {
        return (float) DB::table('admin_wallets')->where('admin_id', 1)->value('commission_earned');
    }

    private function isGiven(int $product): bool
    {
        return (bool) DB::table('auction_products')->where('id', $product)->value('admin_commission_given');
    }

    /** @return list<array{string, string, float}> */
    private function records(string $table): array
    {
        return DB::table($table)->orderBy('id')->get()
            ->map(static fn (object $row): array => [$row->payment_status, $row->transaction_ref, (float) $row->amount])->all();
    }

    /** @return list<array{string, string, ?int}> */
    private function receipts(): array
    {
        return DB::table(AuctionCommissionRegister::TABLE)->orderBy('id')->get()
            ->map(static fn (object $row): array => [$row->state, $row->payment_request_id, $row->settled_product_id === null ? null : (int) $row->settled_product_id])->all();
    }

    private function finding(): array
    {
        return app(PaymentsPanel::class)->data('24h', Request::create('/'))['findings']['auction_commission_paid_again'];
    }
}
