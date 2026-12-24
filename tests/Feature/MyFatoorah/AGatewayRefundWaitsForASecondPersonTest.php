<?php

namespace Tests\Feature\MyFatoorah;

use App\Enums\MyFatoorah\AttemptStatus;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\MyFatoorahRefund;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\DrivesTheAdminRefund;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TellsHowACriticalChangeWaits;

/**
 * A refund sent through the gateway from its own screen asks for the password and, from the amount of its currency, for a second person (g:297).
 *
 * The screen has a comment, which nobody has to write. So the proof here is the password, and the reason the second person reads is the one
 * typed for them, or the comment when there is one. The storyline is told on a payment of 150 riyals in a shop that sets the amount at 150, and
 * the gateway is asked for nothing until the refund goes through.
 */
class AGatewayRefundWaitsForASecondPersonTest extends MyFatoorahTestCase
{
    use DrivesTheAdminRefund;
    use RestoresLanguageFiles;
    use TellsHowACriticalChangeWaits;

    private const SETUP_ROLE = 3;

    private const THE_ONE_WHO_ASKS = 3;

    private const THEIR_COLLEAGUE = 4;

    private const PAID = 150.0;

    private const REFERENCE = 'TXN-SECOND-PERSON';

    private MyFatoorahPaymentAttempt $payment;

    private MyFatoorahPaymentAttempt $anotherPayment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->configureGateway();
        $this->addTheRefundingAdmin();
        DB::table('admin_roles')->insert(['id' => self::SETUP_ROLE, 'name' => 'Third-party setup', 'module_access' => json_encode(['3rd_party_setup']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => self::THE_ONE_WHO_ASKS, 'name' => 'Integrations admin', 'email' => 'integrations@example.test', 'admin_role_id' => self::SETUP_ROLE],
            ['id' => self::THEIR_COLLEAGUE, 'name' => 'Another integrations admin', 'email' => 'more-integrations@example.test', 'admin_role_id' => self::SETUP_ROLE],
        ]);
        $this->letTheAdministratorsIn();
        $this->payment = $this->aPaymentTakenIn('SAR', self::REFERENCE);
        $this->anotherPayment = $this->aPaymentTakenIn('SAR', 'TXN-ANOTHER');
        Http::fake(['*/v3/refunds' => Http::response(['IsSuccess' => true, 'Data' => ['Refund' => ['Id' => 'RF-1', 'Reference' => '2026000012', 'Status' => 'Pending']]], 201)]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the change the storyline is told of ------------------------------------------------------------------------------

    protected function makeTheChange(array $typed): string
    {
        return $this->giveBack(payment: $this->payment, typed: $typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->giveBack(payment: $this->anotherPayment, typed: $typed);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->isAskedOfTheGateway(payment: $this->payment);
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->isAskedOfTheGateway(payment: $this->anotherPayment);
    }

    protected function undoTheChange(): void
    {
        MyFatoorahRefund::query()->delete();
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets('second_approver_refund_amount_sar', self::PAID);
    }

    protected function theOneWhoAsks(): int
    {
        return self::THE_ONE_WHO_ASKS;
    }

    protected function theSecondPerson(): int
    {
        return self::THEIR_COLLEAGUE;
    }

    // ---- what the gateway hears -------------------------------------------------------------------------------------------

    public function test_the_gateway_hears_nothing_until_the_refund_goes_through(): void
    {
        $this->askForThePasswordAgain();
        $this->makeTheChange([]);
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProofAndTheReason());
        Http::assertNothingSent();

        $this->approvedBy($this->theSecondPerson());
        Http::assertNothingSent();

        $this->makeTheChange($this->theProof());
        Http::assertSentCount(1);
    }

    // ---- from which amount, and in which money ----------------------------------------------------------------------------

    public function test_below_the_amount_the_password_is_enough(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopSets('second_approver_refund_amount_sar', '150.01');

        $this->makeTheChange($this->theProof());

        $this->assertTrue($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests());
    }

    /** What the gateway was already asked to give back of the same payment counts, so a large refund is not made of small ones. */
    public function test_parts_of_one_payment_are_counted_together(): void
    {
        $this->theShopSets('second_approver_refund_amount_sar', 100);

        $this->giveBack(payment: $this->payment, typed: ['comment' => 'The first box'], amount: 60);
        $this->assertSame(['60.00'], $this->whatWasAskedOfTheGateway(payment: $this->payment), 'sixty is below a hundred');

        $this->giveBack(payment: $this->payment, typed: ['comment' => 'The second box'], amount: 60);
        $this->assertSame(['60.00'], $this->whatWasAskedOfTheGateway(payment: $this->payment), 'and a hundred and twenty is not');
        $this->assertSame(60.0, (float) $this->theLastRequest()->amount);

        $this->giveBack(payment: $this->anotherPayment, typed: ['comment' => 'Another customer'], amount: 60);
        $this->assertSame(['60.00'], $this->whatWasAskedOfTheGateway(payment: $this->anotherPayment), 'another payment is another customer\'s');
    }

    /** A payment taken in dinars is given back in dinars, and only the amount set for dinars says anything about it. */
    public function test_a_payment_in_another_currency_is_judged_by_the_amount_of_that_currency(): void
    {
        $this->theShopAsksASecondPerson();
        $inDinars = $this->aPaymentTakenIn('KWD', 'TXN-DINARS');

        $this->giveBack(payment: $inDinars, typed: ['comment' => 'Returned']);
        $this->assertTrue($this->isAskedOfTheGateway(payment: $inDinars), 'the amount in riyals says nothing about dinars');

        MyFatoorahRefund::query()->delete();
        $this->theShopSets('second_approver_refund_amount_kwd', 20);
        $this->giveBack(payment: $inDinars, typed: ['comment' => 'Returned']);
        $this->assertFalse($this->isAskedOfTheGateway(payment: $inDinars));
        $this->assertSame('KWD', $this->theLastRequest()->currency);
    }

    // ---- what the second person is told -----------------------------------------------------------------------------------

    public function test_the_comment_is_the_reason_where_no_other_was_typed(): void
    {
        $this->theShopAsksASecondPerson();

        $this->makeTheChange(['comment' => 'The box arrived open']);

        $this->assertSame('The box arrived open', $this->theLastRequest()->request_note);
        $this->assertSame('3rd_party_setup', $this->theLastRequest()->permission);
    }

    /** The refund is of the market whose order it pays back; a payment of several orders names none, and is for somebody of every market. */
    public function test_the_request_is_of_the_market_of_the_order(): void
    {
        $this->theShopAsksASecondPerson();
        (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        app()->forgetInstance(OrderStorefrontSnapshot::class);
        $sale = ['customer_id' => 7, 'order_status' => 'confirmed', 'payment_status' => 'paid', 'transaction_ref' => self::REFERENCE, 'order_amount' => self::PAID, OrderStorefrontSnapshot::COLUMN => 'KW'];
        DB::table('orders')->insert(['id' => 5001] + $sale);

        $this->makeTheChange($this->theirReason());
        $this->assertSame('KW', $this->theLastRequest()->country);

        DB::table('orders')->insert(['id' => 5002] + $sale);
        $this->makeTheChange($this->theirReason() + ['comment' => 'Both parcels']);
        $this->assertNull($this->theLastRequest()->country);
    }

    /** An amount the screen itself refuses is refused before anybody else is asked about it. */
    public function test_an_amount_that_is_none_opens_no_request(): void
    {
        $this->theShopAsksASecondPerson();

        foreach (['', '0', '-3', 'all of it'] as $amount) {
            $this->giveBack(payment: $this->payment, typed: $this->theirReason(), amount: $amount);
        }

        $this->assertSame(0, $this->howManyRequests());
        Http::assertNothingSent();
    }

    // ---- what the tests send and read -------------------------------------------------------------------------------------

    private function giveBack(MyFatoorahPaymentAttempt $payment, array $typed, int|float|string $amount = self::PAID): string
    {
        return $this->toldBy($this->signedInAs($this->theOneWhoAsks())->post(
            route('admin.third-party.payment-method.myfatoorah.attempts.refund', ['attempt' => $payment->id]),
            ['amount' => $amount] + $typed,
        ));
    }

    private function aPaymentTakenIn(string $currency, string $reference): MyFatoorahPaymentAttempt
    {
        return MyFatoorahPaymentAttempt::create([
            'payment_request_id' => $this->makePaymentRequest(['transaction_id' => $reference, 'is_paid' => true, 'currency_code' => $currency]),
            'attempt_number' => 1,
            'external_identifier' => 'pk-' . strtolower($reference),
            'expected_amount' => '150.00',
            'expected_currency' => $currency,
            'captured_amount' => '150.00',
            'captured_currency' => $currency,
            'status' => AttemptStatus::Paid->value,
            'mode' => 'test',
            'payment_id' => 'PAY-' . $reference,
            'invoice_id' => 'INV-' . $reference,
            'verified_at' => now(),
            'settled_at' => now(),
            'hook_completed_at' => now(),
        ]);
    }

    private function isAskedOfTheGateway(MyFatoorahPaymentAttempt $payment): bool
    {
        return $this->whatWasAskedOfTheGateway(payment: $payment) === ['150.00'];
    }

    /** @return list<string> the amounts of the refunds this platform has asked the gateway for */
    private function whatWasAskedOfTheGateway(MyFatoorahPaymentAttempt $payment): array
    {
        return MyFatoorahRefund::query()->where('payment_attempt_id', $payment->id)->orderBy('id')->pluck('amount')
            ->map(static fn (mixed $amount): string => number_format((float) $amount, 2, '.', ''))->all();
    }
}
