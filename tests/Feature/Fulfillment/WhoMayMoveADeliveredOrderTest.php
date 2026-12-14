<?php

namespace Tests\Feature\Fulfillment;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * Who may move an order that is ALREADY delivered, on each of the five channels that write that column.
 *
 * Four of the five refuse every move out of `delivered` with one message, `order_is_already_delivered`: the vendor panel
 * (`Vendor\Order\OrderController::updateStatus:681`), seller API v2 (`:287`), seller API v3 (`:549`) and the courier's app
 * (`DeliveryManController::update_order_status:179`). The admin panel has no such refusal and writes whatever is posted, so it is the
 * ONLY surface on the platform that can move a delivered order at all.
 *
 * That is NOT a missing guard to copy across, which is how the asymmetry first read. `returned` and `failed` are two of the eight
 * statuses `orders.order_status` may hold, nothing else in `app` writes either of them to that column, and a delivered parcel coming
 * back is exactly what they are for -- so the admin panel's freedom is the platform's only way to record a return, and adding the
 * vendor's refusal to it would take the return path away. What the measurement shows instead is TWO questions, neither of them this
 * test's to answer:
 *
 *   1. No seller-facing surface can record that a delivered parcel came back. A vendor, the live seller app and the courier are all
 *      answered `order_is_already_delivered` for `returned` in exactly the words they are answered for `confirmed`, so the refusal
 *      does not distinguish "you may not re-open a delivered order" from "you may not record its return". The second is very
 *      unlikely to be what was meant, because the first is what the message says.
 *   2. The admin panel may also move a delivered order BACK into the live pipeline, or cancel it. A cancellation restores the line's
 *      units (`OrderRepository::updateStockOnOrderStatusChange`, which treats `canceled`, `returned` and `failed` alike) although
 *      the parcel is with the customer, and runs the cancellation refund. The stock move is idempotent per line, so nothing is
 *      counted twice; what it is not is a return, which is the status that says a parcel came back.
 *
 * So this file pins the table and nothing else. No behaviour is changed and no switch is added: which moves out of `delivered` each
 * surface may make is an owner's question, and both halves of it are recorded with the measurement in docs/gcc.
 */
class WhoMayMoveADeliveredOrderTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const ORDER = 500;

    /** The one message all four seller-facing channels answer with, whatever the move. */
    private const THE_ONE_REFUSAL = 'already delivered';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * The four channels that refuse, by the helper that drives each and by the status that is a RE-OPEN on that channel.
     *
     * The courier's app bounds the posted status to `delivered,canceled,returned,out_for_delivery` of its own
     * (`update_order_status`'s validator), so `confirmed` is answered "The selected status is invalid." there and is not a measure
     * of anything. The re-open each channel is asked for is therefore one its own list accepts, so that what the case measures is
     * the already-delivered refusal and not a status list.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function theFourChannelsThatRefuse(): array
    {
        return [
            'the vendor panel' => ['deliverThroughVendorPanel', 'confirmed'],
            'seller API v2' => ['deliverThroughSellerApiV2', 'confirmed'],
            "seller API v3, the live seller app" => ['deliverThroughSellerApiV3OrderDetailStatus', 'confirmed'],
            "the courier's app" => ['deliverThroughDeliveryManApp', 'out_for_delivery'],
        ];
    }

    /** @return array<string, array{0: string}> */
    public static function theEightStatuses(): array
    {
        $rows = [];
        foreach (Order::ORDER_STATUSES as $status) {
            $rows[$status] = [$status];
        }

        return $rows;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('theFourChannelsThatRefuse')]
    public function test_a_seller_facing_channel_refuses_every_move_out_of_delivered(string $deliver, string $reopen): void
    {
        foreach (['returned', 'canceled', $reopen] as $destination) {
            $this->aDeliveredOrder();

            $said = $this->messageOf($this->{$deliver}(self::ORDER, $destination));

            $this->assertSame('delivered', $this->statusOfTheOrder(), 'the order moved to ' . $destination);
            $this->assertStringContainsStringIgnoringCase(self::THE_ONE_REFUSAL, $said, 'the refusal for ' . $destination);
        }
    }

    /**
     * The same words for a return as for a re-open, which is the first of the two questions in this file's docblock: the refusal
     * reads as "a delivered order is finished" and is also the answer to "this parcel came back".
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('theFourChannelsThatRefuse')]
    public function test_the_refusal_does_not_distinguish_a_return_from_a_reopen(string $deliver, string $reopen): void
    {
        $this->aDeliveredOrder();
        $forAReturn = $this->messageOf($this->{$deliver}(self::ORDER, 'returned'));

        $this->aDeliveredOrder();
        $forAReopen = $this->messageOf($this->{$deliver}(self::ORDER, $reopen));

        $this->assertSame($forAReopen, $forAReturn);
    }

    /** Characterization, NOT ENDORSED: the admin panel writes whatever of the eight is posted, on an order already delivered. */
    #[\PHPUnit\Framework\Attributes\DataProvider('theEightStatuses')]
    public function test_the_admin_panel_moves_a_delivered_order_to_any_of_the_eight_statuses(string $destination): void
    {
        $this->aDeliveredOrder();

        $this->deliverThroughAdminPanel(self::ORDER, $destination);

        $this->assertSame($destination, $this->statusOfTheOrder());
    }

    /**
     * The gap, stated as one assertion: a return is recordable from the admin panel and from nowhere else, so the surface that
     * holds the parcel's history -- the seller's, the courier's -- cannot record what happened to it.
     */
    public function test_a_return_can_be_recorded_from_the_admin_panel_and_from_no_other_surface(): void
    {
        $recorded = [];

        foreach (['deliverThroughAdminPanel', 'deliverThroughVendorPanel', 'deliverThroughSellerApiV2', 'deliverThroughSellerApiV3OrderDetailStatus', 'deliverThroughDeliveryManApp'] as $channel) {
            $this->aDeliveredOrder();
            $this->{$channel}(self::ORDER, 'returned');

            $recorded[$channel] = $this->statusOfTheOrder();
        }

        $this->assertSame([
            'deliverThroughAdminPanel' => 'returned',
            'deliverThroughVendorPanel' => 'delivered',
            'deliverThroughSellerApiV2' => 'delivered',
            'deliverThroughSellerApiV3OrderDetailStatus' => 'delivered',
            'deliverThroughDeliveryManApp' => 'delivered',
        ], $recorded);
    }

    /** One delivered order, paid, with a seller and a courier on it, and nothing left over from the attempt before. */
    private function aDeliveredOrder(): void
    {
        DB::table('orders')->where('id', self::ORDER)->delete();
        DB::table('order_transactions')->where('order_id', self::ORDER)->delete();

        $this->makeOrder(id: self::ORDER, attributes: [
            'order_status' => 'delivered',
            'payment_status' => 'paid',
            'payment_method' => 'cash_on_delivery',
            'seller_id' => self::SELLER_ID,
            'seller_is' => 'seller',
            'delivery_man_id' => self::DELIVERY_MAN_ID,
        ]);
    }

    private function statusOfTheOrder(): string
    {
        return (string) DB::table('orders')->where('id', self::ORDER)->value('order_status');
    }

    private function messageOf(mixed $response): string
    {
        $body = json_decode((string) $response->getContent(), true);

        return (string) ($body['message'] ?? json_encode($body));
    }
}
