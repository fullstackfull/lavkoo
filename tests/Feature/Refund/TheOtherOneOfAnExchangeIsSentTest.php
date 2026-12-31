<?php

namespace Tests\Feature\Refund;

use App\Services\Refund\ExchangeOfAReturn;
use App\Services\Refund\PiecesOfALine;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsTheSettlementTables;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\Wallet\WalletTables;

/** The red of a pair is sent back for the blue: the blue goes out as an order of its own that costs nothing, and no account of the shop, the platform or the customer moves. */
class TheOtherOneOfAnExchangeIsSentTest extends ApiAddressTestCase
{
    use BuildsTheSettlementTables;
    use FollowsASaleThroughTheSellersAccounts;

    private const KINDS = [['type' => 'Red', 'price' => 50, 'sku' => 'R', 'qty' => 8], ['type' => 'Blue', 'price' => 50, 'sku' => 'B', 'qty' => 3], ['type' => 'Gold', 'price' => 70, 'sku' => 'G', 'qty' => 5], ['type' => 'Green', 'price' => 40, 'sku' => 'N', 'qty' => 0]];

    private object $order;

    private int $line;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheLedgerOfTheCustomersWallet();
        $this->createTheSettlementTables();
        (require database_path('migrations/2027_05_05_100000_tell_a_return_by_its_pieces.php'))->up();
        WalletTables::setSetting(PiecesOfALine::RULE, '1');
        WalletTables::setSetting(ExchangeOfAReturn::RULE, '1');

        $this->order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 50, quantity: 2);
        $this->deliverTheOrder($this->order);
        $this->line = (int) DB::table('order_details')->where('order_id', $this->order->id)->value('id');
        DB::table('order_details')->where('id', $this->line)->update(['variant' => 'Red', 'variation' => json_encode(['Color' => 'Red'])]);
        DB::table('products')->where('id', self::SAUDI_PRODUCT)->update(['variation' => json_encode(self::KINDS), 'current_stock' => 16, 'product_type' => 'physical', 'status' => 1]);
    }

    public function test_the_form_offers_what_is_there_and_costs_no_more(): void
    {
        $offered = $this->asTheApp(customer: $this->order->customer, country: 'SA')->getJson('/api/v1/customer/order/refund?order_details_id=' . $this->line)->assertOk()->json('exchange');

        $this->assertSame(['Red', 'Blue'], array_column($offered, 'variant'));
        $this->ask(['wanted' => 'exchange', 'wanted_variant' => 'Gold'])->assertStatus(302);
        $this->ask(['wanted' => 'exchange', 'wanted_variant' => 'Green'])->assertStatus(302);
        WalletTables::setSetting(ExchangeOfAReturn::RULE, '0');
        $this->ask(['wanted' => 'exchange', 'wanted_variant' => 'Blue'])->assertStatus(302);
        $this->assertDatabaseCount('refund_requests', 0);
    }

    public function test_the_other_one_goes_out_once_and_no_money_moves(): void
    {
        $this->ask(['wanted' => 'exchange', 'wanted_variant' => 'Blue', 'quantity' => 1])->assertOk();
        $refund = DB::table('refund_requests')->sole();
        $books = $this->accounts();

        $this->sendTheOther($refund->id);
        $this->assertSame(1, DB::table('orders')->count(), 'nothing is sent before the request is accepted');

        $this->accept($refund->id);
        $this->sendTheOther($refund->id);
        $this->sendTheOther($refund->id);

        $sent = DB::table('orders')->where('id', '!=', $this->order->id)->sole();
        $this->assertSame([0.0, 0.0, 0.0, 'confirmed', 'paid', 'exchange'], [(float) $sent->order_amount, (float) $sent->shipping_cost, (float) $sent->admin_commission, $sent->order_status, $sent->payment_status, $sent->payment_method]);
        $this->assertSame([(int) $this->order->customer_id, $this->order->shipping_address_data], [(int) $sent->customer_id, $sent->shipping_address_data]);
        $line = DB::table('order_details')->where('order_id', $sent->id)->sole();
        $this->assertSame(['Blue', '{"Color":"Blue"}', 1, 0.0, 0.0, 0.0], [$line->variant, $line->variation, (int) $line->qty, (float) $line->price, (float) $line->tax, (float) $line->discount]);

        $product = DB::table('products')->where('id', self::SAUDI_PRODUCT)->sole();
        $this->assertSame([15, [8, 2, 5, 0]], [(int) $product->current_stock, array_column(json_decode($product->variation, true), 'qty')]);
        $done = DB::table('refund_requests')->sole();
        $this->assertSame(['refunded', 0.0, (int) $sent->id], [$done->status, (float) $done->amount, (int) $done->exchange_order_id]);
        $this->assertSame($books, $this->accounts());
        $this->assertDatabaseCount('refund_transactions', 0);

        $this->deliverTheOrder($sent);
        $this->assertSame($books, $this->accounts(), 'handing it over earns nobody anything');
        $this->ask(['quantity' => 1])->assertOk();
        $this->assertSame(50.0, (float) DB::table('refund_requests')->latest('id')->value('amount'), 'the other piece is still worth its money');
    }

    public function test_one_that_was_sold_since_is_not_sent_and_the_money_can_go_back_instead(): void
    {
        $this->ask(['wanted' => 'exchange', 'wanted_variant' => 'Blue'])->assertOk();
        $refund = DB::table('refund_requests')->sole();
        $this->accept($refund->id);
        $kinds = self::KINDS;
        $kinds[1]['qty'] = 1;
        DB::table('products')->where('id', self::SAUDI_PRODUCT)->update(['variation' => json_encode($kinds)]);

        $this->sendTheOther($refund->id);
        $this->assertSame([1, 'approved'], [DB::table('orders')->count(), DB::table('refund_requests')->value('status')]);

        $this->approveTheRefund($refund);
        $this->assertSame([100.0, 'refunded'], [(float) DB::table('refund_transactions')->sole()->amount, DB::table('refund_requests')->value('status')]);
        $this->sendTheOther($refund->id);
        $this->assertSame(1, DB::table('orders')->count(), 'the money went back, so nothing else is sent');
    }

    public function test_the_shop_sends_it_from_its_app(): void
    {
        $this->ask(['wanted' => 'exchange', 'wanted_variant' => 'Blue'])->assertOk();
        $refund = DB::table('refund_requests')->sole();
        $this->sellerApp('post', 'refund/send-another', ['refund_request_id' => $refund->id])->assertStatus(403);
        $this->accept($refund->id);

        $sent = $this->sellerApp('post', 'refund/send-another', ['refund_request_id' => $refund->id])->assertOk()->json('order_id');
        $this->assertSame(2, (int) DB::table('order_details')->where('order_id', $sent)->value('qty'));
        $this->sellerApp('post', 'refund/send-another', ['refund_request_id' => 999])->assertNotFound();
    }

    /** @param array<string, mixed> $more */
    private function ask(array $more): TestResponse
    {
        $this->flushHeaders();
        $answer = $this->asCustomer($this->order->customer)->postJson('/api/v1/customer/order/refund-store', $more + ['order_details_id' => $this->line, 'amount' => 1, 'refund_reason' => 'I would like another colour']);
        $this->flushHeaders();

        return $answer;
    }

    private function accept(int $refund): void
    {
        $this->openTheAdminPanel();
        $this->postJson(route('admin.refund-section.refund.refund-status-update'), ['id' => $refund, 'refund_status' => 'approved', 'approved_note' => 'Send it to us'])->assertOk()->assertJsonMissing(['error']);
        $this->flushHeaders();
    }

    private function sendTheOther(int $refund): void
    {
        $this->openTheAdminPanel();
        $this->post(route('admin.refund-section.refund.send-another', ['id' => $refund]))->assertRedirect();
        $this->flushHeaders();
    }

    /** @return array<string, string> */
    private function accounts(): array
    {
        return array_map(static fn (string $table): string => DB::table($table)->get()->map(static fn (object $row): array => array_diff_key((array) $row, ['updated_at' => 0]))->toJson(), [
            'the shop' => 'seller_wallets', 'the platform' => 'admin_wallets', 'the ledger' => 'vendor_ledger_entries', 'the wallet of the customer' => 'wallet_transactions',
        ]);
    }
}
