<?php

namespace Tests\Feature\Refund;

use App\Services\Marketplace\VendorLedger;
use App\Services\Refund\SecondLookAtARefusal;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\Wallet\WalletTables;

/** A shop refuses a return: its customer may ask the platform once, within the days the owner has set, and what the shop earned with the line waits until it is decided. */
class ACustomerAsksForASecondLookTest extends ApiAddressTestCase
{
    use BuildsTheSettlementTables;
    use FollowsASaleThroughTheSellersAccounts;

    private object $order;

    private int $line;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheLedgerOfTheCustomersWallet();
        $this->createTheSettlementTables();
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
        // vendor_ledger_entries.settlement_id is a column of the dump; the ledger of this world leaves it out.
        if (!Schema::hasColumn('vendor_ledger_entries', 'settlement_id')) {
            Schema::table('vendor_ledger_entries', static fn (Blueprint $table) => $table->unsignedBigInteger('settlement_id')->nullable());
        }
        WalletTables::setSetting(SecondLookAtARefusal::DAYS, '7');

        $this->order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100);
        $this->deliverTheOrder($this->order);
        $this->line = (int) DB::table('order_details')->where('order_id', $this->order->id)->value('id');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_a_refusal_of_the_shop_is_looked_at_once_and_only_the_platform_decides(): void
    {
        $refund = $this->refusedByTheShop();
        $this->assertTrue($this->told()['may_be_asked']);

        $this->ask($refund)->assertOk();
        $this->ask($refund)->assertStatus(403);
        $this->assertDatabaseHas('refund_requests', ['id' => $refund, 'status' => 'pending', 'change_by' => 'admin']);
        $this->assertDatabaseHas('refund_objections', ['refund_request_id' => $refund, 'against' => 'refusal', 'state' => 'open', 'message' => 'The bottle was open']);

        $this->sellerApp('post', 'refund/refund-status-update', ['refund_request_id' => $refund, 'refund_status' => 'rejected', 'note' => 'No'])->assertStatus(403);
        $this->sellerApp('post', 'refund/second-look', ['refund_request_id' => $refund, 'message' => 'It left us sealed'])->assertOk();
        $this->sellerApp('post', 'refund/second-look', ['refund_request_id' => $refund, 'message' => 'Once more'])->assertStatus(403);
        $told = $this->told();
        $this->assertSame([false, true, 'It left us sealed'], [$told['may_be_asked'], $told['is_open'], $told['shop_answer']]);

        $this->decide($refund, 'rejected');
        $this->assertDatabaseHas('refund_objections', ['refund_request_id' => $refund, 'state' => 'closed']);
        $this->ask($refund)->assertStatus(403);
    }

    public function test_what_the_shop_earned_with_the_line_waits_for_the_decision(): void
    {
        DB::table('vendor_ledger_entries')->update(['available_at' => now()->subDay()]);
        app(VendorLedger::class)->releaseMatured();
        $this->assertSame(0, $this->waitingEntries());
        $refund = $this->refusedByTheShop();

        $this->ask($refund)->assertOk();
        $held = $this->waitingEntries();
        $this->assertGreaterThan(0, $held);
        app(VendorLedger::class)->releaseMatured();
        $this->assertSame($held, $this->waitingEntries());

        $this->decide($refund, 'rejected');
        app(VendorLedger::class)->releaseMatured();
        $this->assertSame(0, $this->waitingEntries());
    }

    public function test_a_shop_that_does_not_answer_in_its_hours_can_be_passed_over(): void
    {
        WalletTables::setSetting('ops_returns_response_hours', '48');
        $refund = $this->asked();
        $this->ask($refund)->assertStatus(403);

        DB::table('refund_requests')->where('id', $refund)->update(['created_at' => now()->subHours(49)]);
        $this->ask($refund)->assertOk();
        $this->assertDatabaseHas('refund_objections', ['refund_request_id' => $refund, 'against' => 'silence']);
    }

    public function test_it_is_not_offered_when_it_is_off_too_late_or_the_platform_refused(): void
    {
        $refund = $this->refusedByTheShop();
        WalletTables::setSetting(SecondLookAtARefusal::DAYS, '0');
        $this->assertNull($this->told());
        $this->ask($refund)->assertStatus(403);

        WalletTables::setSetting(SecondLookAtARefusal::DAYS, '7');
        DB::table('refund_statuses')->update(['created_at' => now()->subDays(8)]);
        $this->ask($refund)->assertStatus(403);

        DB::table('refund_statuses')->update(['created_at' => now()]);
        DB::table('refund_requests')->update(['change_by' => 'admin']);
        $this->ask($refund)->assertStatus(403);
        $this->assertDatabaseCount('refund_objections', 0);
    }

    public function test_nobody_asks_about_the_return_of_another(): void
    {
        $refund = $this->refusedByTheShop();
        $this->flushHeaders();

        $this->asCustomer($this->makeCustomer())->postJson('/api/v1/customer/order/refund-second-look', ['refund_request_id' => $refund, 'message' => 'Mine'])->assertNotFound();
    }

    private function asked(): int
    {
        $this->flushHeaders();
        $this->asCustomer($this->order->customer)->postJson('/api/v1/customer/order/refund-store', ['order_details_id' => $this->line, 'amount' => 1, 'refund_reason' => 'It leaks'])->assertOk();
        $this->flushHeaders();

        return (int) DB::table('refund_requests')->latest('id')->value('id');
    }

    private function refusedByTheShop(): int
    {
        $refund = $this->asked();
        $this->sellerApp('post', 'refund/refund-status-update', ['refund_request_id' => $refund, 'refund_status' => 'rejected', 'note' => 'It was opened'])->assertOk();

        return $refund;
    }

    private function ask(int $refund): TestResponse
    {
        $this->flushHeaders();
        $answer = $this->asCustomer($this->order->customer)->postJson('/api/v1/customer/order/refund-second-look', ['refund_request_id' => $refund, 'message' => 'The bottle was open']);
        $this->flushHeaders();

        return $answer;
    }

    /** @return array<string, mixed>|null */
    private function told(): ?array
    {
        $this->flushHeaders();
        $told = $this->asCustomer($this->order->customer)->getJson('/api/v1/customer/order/refund-details?id=' . $this->line)->assertOk()->json('requests.0.second_look');
        $this->flushHeaders();

        return $told;
    }

    private function decide(int $refund, string $as): void
    {
        $this->openTheAdminPanel();
        $this->postJson(route('admin.refund-section.refund.refund-status-update'), ['id' => $refund, 'refund_status' => $as, 'rejected_note' => 'The photographs show it was used'])->assertOk()->assertJsonMissing(['error']);
        $this->flushHeaders();
    }

    private function waitingEntries(): int
    {
        return DB::table('vendor_ledger_entries')->where(['reference_type' => 'order_details', 'reference_id' => $this->line, 'status' => 'pending'])->count();
    }
}
