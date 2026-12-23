<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplAttemptOperation;
use App\Models\BnplPaymentAttempt;
use App\Models\RefundRequest;
use App\Services\Approvals\RefundApproval;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAnOrderPaidLater;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\TellsHowACriticalChangeWaits;
use Tests\Support\Wallet\WalletTables;

/**
 * Money that goes back through a pay-later provider asks for the password and, from the amount of its currency, for a second person (g:297, D2-09).
 *
 * The storyline is told on a promise of 100 dinars in a shop that sets the amount at 40, at the refund form of the order page. The page of a promise
 * whose payment was never concluded posts the same amount to an address of its own, and the refund desk counts what either of them sent.
 */
class ARefundOfAPromiseWaitsForASecondPersonTest extends ApiAddressTestCase
{
    use BuildsAnOrderPaidLater;
    use RestoresLanguageFiles;
    use TellsHowACriticalChangeWaits;

    private const ORDER = 101;

    private const ANOTHER_ORDER = 102;

    private const ORDERS_ROLE = 2;

    private const THE_ONE_WHO_ASKS = 2;

    private const THEIR_COLLEAGUE = 3;

    private BnplPaymentAttempt $promise;

    private BnplPaymentAttempt $anotherPromise;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->createOrderPipelineTables();
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        $this->buildTheDeskOfOrdersPaidLater();
        $this->provider->willAnswerTo('refund', $this->done());
        DB::table('admin_roles')->insert(['id' => self::ORDERS_ROLE, 'name' => 'Orders', 'module_access' => json_encode(['orders']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => self::THE_ONE_WHO_ASKS, 'name' => 'Orders admin', 'email' => 'orders@example.test', 'admin_role_id' => self::ORDERS_ROLE],
            ['id' => self::THEIR_COLLEAGUE, 'name' => 'Another orders admin', 'email' => 'more-orders@example.test', 'admin_role_id' => self::ORDERS_ROLE],
        ]);
        $this->letTheAdministratorsIn();
        $this->promise = $this->aCapturedPromiseOf(self::ORDER);
        $this->anotherPromise = $this->aCapturedPromiseOf(self::ANOTHER_ORDER);
    }

    protected function tearDown(): void
    {
        $this->dropTheApprovalTables();
        Schema::dropIfExists('order_edit_histories');
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function aCapturedPromiseOf(int $order): BnplPaymentAttempt
    {
        $promise = $this->aPromiseWithAPaidPayment();
        $this->anOrderPaidBy($promise, id: $order);
        $this->wasCapturedBefore($promise, amount: '100.000');

        return $promise;
    }

    // ---- the change the storyline is told of --------------------------------------------------------------------------------------

    /** @param array<string, mixed> $typed */
    private function sendBack(array $typed, int $order = self::ORDER, string $amount = '40.000'): string
    {
        return $this->toldBy($this->signedInAs(self::THE_ONE_WHO_ASKS)
            ->from("/admin/orders/details/{$order}")
            ->post("/admin/orders/pay-later/{$order}/refund", $typed + ['amount' => $amount, 'request_key' => (string) Str::uuid()]));
    }

    /** @return list<string> */
    private function wentBackOf(BnplPaymentAttempt $promise): array
    {
        return $promise->operations()->where('operation', 'refund')->orderBy('id')->get()->pluck('amount')->all();
    }

    protected function makeTheChange(array $typed): string
    {
        return $this->sendBack($typed);
    }

    protected function makeAnotherChange(array $typed): string
    {
        return $this->sendBack($typed, order: self::ANOTHER_ORDER);
    }

    protected function theChangeIsMade(): bool
    {
        return $this->wentBackOf($this->promise) !== [];
    }

    protected function theOtherChangeIsMade(): bool
    {
        return $this->wentBackOf($this->anotherPromise) !== [];
    }

    protected function undoTheChange(): void
    {
        BnplAttemptOperation::query()->where('operation', 'refund')->delete();
        $this->promise->refresh()->update(['refunded_amount' => 0, 'status' => AttemptStatus::Captured->value]);
    }

    protected function theShopAsksASecondPerson(): void
    {
        $this->theShopSets('second_approver_refund_amount_kwd', 40);
    }

    protected function theOneWhoAsks(): int
    {
        return self::THE_ONE_WHO_ASKS;
    }

    protected function theSecondPerson(): int
    {
        return self::THEIR_COLLEAGUE;
    }

    // ---- from which amount, and of what -------------------------------------------------------------------------------------------

    public function test_parts_of_one_promise_are_counted_together(): void
    {
        $this->theShopAsksASecondPerson();

        $this->sendBack(['reason' => 'the first box'], amount: '25.000');
        $this->assertSame(['25.000'], $this->wentBackOf($this->promise), 'twenty-five is below forty');

        $this->sendBack(['reason' => 'the second box'], amount: '15.000');
        $this->assertSame(['25.000'], $this->wentBackOf($this->promise), 'and forty in all is not');
        $request = $this->theLastRequest();
        $this->assertSame([15.0, 'KWD', 'the second box'], [(float) $request->amount, $request->currency, $request->request_note]);

        $this->sendBack(['reason' => 'another customer'], order: self::ANOTHER_ORDER, amount: '15.000');
        $this->assertSame(['15.000'], $this->wentBackOf($this->anotherPromise));
    }

    /** A part nobody has answered about holds its amount, so it counts like one that went. */
    public function test_a_part_that_has_no_answer_yet_counts(): void
    {
        $this->theShopAsksASecondPerson();
        $this->provider->willNotAnswer('refund');
        $this->sendBack(['reason' => 'the first box'], amount: '39.000');

        $this->sendBack(['reason' => 'the second box'], amount: '1.000');

        $this->assertSame(1, $this->provider->timesAsked('refund'));
        $this->assertSame(1, $this->howManyRequests());
    }

    /** @return array<string, array{string}> */
    public static function whatNobodyCanSend(): array
    {
        return ['more than was taken' => ['100.001'], 'a word' => ['all of it'], 'finer than the currency' => ['50.0005']];
    }

    #[DataProvider('whatNobodyCanSend')]
    public function test_what_cannot_be_sent_is_refused_and_nobody_else_is_asked_about_it(string $amount): void
    {
        $this->theShopAsksASecondPerson();

        $this->sendBack($this->theirReason(), amount: $amount);

        $this->assertSame(0, $this->howManyRequests());
        $this->assertSame([], $this->provider->calls);
    }

    public function test_the_amount_of_another_currency_says_nothing_about_dinars(): void
    {
        $this->theShopSets('second_approver_refund_amount_sar', 1);

        $this->sendBack([]);

        $this->assertSame(['40.000'], $this->wentBackOf($this->promise));
    }

    public function test_the_request_is_of_the_market_of_the_order(): void
    {
        $this->theShopAsksASecondPerson();
        $this->soldInKuwait(self::ORDER);

        $this->makeTheChange($this->theirReason());

        $this->assertSame(['KW', 'orders'], [$this->theLastRequest()->country, $this->theLastRequest()->permission]);
    }

    // ---- the page of promises that never became an order --------------------------------------------------------------------------

    public function test_the_page_of_waiting_promises_asks_the_same(): void
    {
        $waiting = $this->aPromiseWithAPaidPayment(overrides: ['hook_completed_at' => null, 'hook_attempts' => 3]);
        $this->wasCapturedBefore($waiting, amount: '100.000');
        $this->theShopAsksASecondPerson();
        $this->askForThePasswordAgain();
        $send = fn (array $typed): string => $this->toldBy($this->signedInAs(self::THE_ONE_WHO_ASKS)
            ->from('/admin/orders/pay-later-promises')
            ->post("/admin/orders/pay-later-promises/{$waiting->id}/refund", $typed + ['amount' => '100.000', 'request_key' => (string) Str::uuid()]));

        $send($this->theirReason());
        $this->assertSame(0, $this->howManyRequests(), 'nobody has said who they are');

        $told = $send($this->theProofAndTheReason());
        $this->assertStringContainsString($this->theLastRequest()->reference, $told);
        $this->assertSame([], $this->wentBackOf($waiting));

        $this->approvedBy(self::THEIR_COLLEAGUE);
        $send($this->theProof());
        $this->assertSame(['100.000'], $this->wentBackOf($waiting));
    }

    // ---- the refund desk ----------------------------------------------------------------------------------------------------------

    /** Thirty sent at the order page and thirty decided at the desk are sixty of one payment, and the desk sees both. */
    public function test_the_refund_desk_counts_what_the_order_page_sent(): void
    {
        $this->theShopSets('second_approver_refund_amount_kwd', 50);
        $this->sendBack([], amount: '30.000');
        $this->assertSame(['30.000'], $this->wentBackOf($this->promise));

        $this->assertNull($this->whyTheDeskWaits(order: self::ANOTHER_ORDER), 'thirty alone are below fifty');
        $this->assertNotNull($this->whyTheDeskWaits(order: self::ORDER));
        $this->assertSame(1, $this->howManyRequests());
    }

    private function whyTheDeskWaits(int $order): ?string
    {
        $this->soldInKuwait($order);
        $refund = RefundRequest::query()->findOrFail(DB::table('refund_requests')->insertGetId([
            'order_id' => $order, 'amount' => 30, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]));
        $this->signedInAs(self::THE_ONE_WHO_ASKS);

        return app(RefundApproval::class)->whyTheRefundDeskWaits(
            request: Request::create('/', 'POST', ['refund_status' => 'refunded', 'payment_method' => 'digitally_paid', 'payment_info' => 'returned'] + $this->theirReason()),
            refund: $refund,
            order: $refund->order,
        );
    }

    private function soldInKuwait(int $order): void
    {
        if (!Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN)) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
            app()->forgetInstance(OrderStorefrontSnapshot::class);
        }
        DB::table('currencies')->where('code', 'KWD')->exists() || WalletTables::addCurrency('KWD', 0.3);
        DB::table('orders')->where('id', $order)->update([OrderStorefrontSnapshot::COLUMN => 'KW', 'currency_code' => 'KWD', 'currency_rate' => 1]);
    }
}
