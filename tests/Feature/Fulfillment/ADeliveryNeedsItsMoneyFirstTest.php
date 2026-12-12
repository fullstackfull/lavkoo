<?php

namespace Tests\Feature\Fulfillment;

use App\Services\Payments\DeliveryMoneyFacts;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst as Rule;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * Whether an order may be marked delivered while its money is not in, on each of the five channels that write that status (D1-11).
 *
 * Marking an order delivered is not only a status: every one of the five channels also writes `payment_status = 'paid'`, settles the shop
 * and the platform's commission and credits the courier. So a delivery written against a prepaid order the gateway never captured books
 * money nobody received and removes the only record that it is owed. Three of the five channels -- the admin panel, the live seller app
 * and the courier's app -- do exactly that today; the vendor panel refuses it, and the seller API v2 refuses every unpaid order including
 * cash on delivery, which is its own deliberate "record the cash first" workflow.
 *
 * The cases below are the table in {@see Rule} measured on this tree, both as the platform runs today and under `one_rule`, which adds the
 * vendor panel's refusal to each channel's own and loosens none of them. The behavioural half drives all five channels so that the table
 * is not only the rule's own arithmetic: what is asserted is the ORDER -- its status and its payment status after the attempt.
 */
class ADeliveryNeedsItsMoneyFirstTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const ORDER = 400;

    /** @var list<string> */
    private const CHANNELS = [Rule::ADMIN_PANEL, Rule::VENDOR_PANEL, Rule::SELLER_API_V2, Rule::SELLER_API_V3, Rule::DELIVERY_MAN_APP];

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

    private function facts(string $paymentMethod, bool $paid = false, string $status = 'delivered'): DeliveryMoneyFacts
    {
        return new DeliveryMoneyFacts(
            statusIsDelivered: $status === 'delivered',
            paymentMethod: $paymentMethod,
            paymentIsPaid: $paid,
        );
    }

    private function reading(string $reading): void
    {
        config([Rule::SETTING => $reading]);
    }

    public function test_as_each_channel_does_today_a_prepaid_order_whose_money_is_not_in_is_refused_by_two_of_the_five(): void
    {
        $this->reading(Rule::AS_EACH_CHANNEL_DOES_TODAY);

        $this->assertSame([
            Rule::ADMIN_PANEL => null,
            Rule::VENDOR_PANEL => Rule::PREPAID_UNPAID,
            Rule::SELLER_API_V2 => Rule::ANY_UNPAID,
            Rule::SELLER_API_V3 => null,
            Rule::DELIVERY_MAN_APP => null,
        ], $this->answersOf($this->facts(paymentMethod: 'paymob')));
    }

    public function test_as_each_channel_does_today_cash_on_delivery_is_refused_only_where_the_cash_is_recorded_first(): void
    {
        $this->reading(Rule::AS_EACH_CHANNEL_DOES_TODAY);

        $this->assertSame([
            Rule::ADMIN_PANEL => null,
            Rule::VENDOR_PANEL => null,
            Rule::SELLER_API_V2 => Rule::ANY_UNPAID,
            Rule::SELLER_API_V3 => null,
            Rule::DELIVERY_MAN_APP => null,
        ], $this->answersOf($this->facts(paymentMethod: 'cash_on_delivery')));
    }

    public function test_one_rule_refuses_a_prepaid_order_whose_money_is_not_in_on_every_channel(): void
    {
        $this->reading(Rule::ONE_RULE);

        $this->assertSame([
            Rule::ADMIN_PANEL => Rule::PREPAID_UNPAID,
            Rule::VENDOR_PANEL => Rule::PREPAID_UNPAID,
            Rule::SELLER_API_V2 => Rule::ANY_UNPAID,
            Rule::SELLER_API_V3 => Rule::PREPAID_UNPAID,
            Rule::DELIVERY_MAN_APP => Rule::PREPAID_UNPAID,
        ], $this->answersOf($this->facts(paymentMethod: 'paymob')));
    }

    public function test_one_rule_leaves_cash_on_delivery_exactly_where_it_was(): void
    {
        $withTheDefault = $this->answersWithReading(Rule::AS_EACH_CHANNEL_DOES_TODAY, $this->facts(paymentMethod: 'cash_on_delivery'));
        $withTheOneRule = $this->answersWithReading(Rule::ONE_RULE, $this->facts(paymentMethod: 'cash_on_delivery'));

        $this->assertSame($withTheDefault, $withTheOneRule, 'cash on delivery is unpaid until it is delivered, on every channel');
    }

    public function test_a_paid_order_and_a_status_that_is_not_delivered_are_refused_by_nothing(): void
    {
        $nothing = array_fill_keys(self::CHANNELS, null);

        foreach ([Rule::AS_EACH_CHANNEL_DOES_TODAY, Rule::ONE_RULE] as $reading) {
            $this->assertSame($nothing, $this->answersWithReading($reading, $this->facts(paymentMethod: 'paymob', paid: true)));
            $this->assertSame($nothing, $this->answersWithReading($reading, $this->facts(paymentMethod: 'paymob', status: 'processing')));
        }
    }

    public function test_the_one_rule_is_never_more_permissive_than_a_channel_is_today(): void
    {
        foreach (['paymob', 'cash_on_delivery', 'offline_payment'] as $method) {
            foreach ([true, false] as $paid) {
                $facts = $this->facts(paymentMethod: $method, paid: $paid);
                $today = $this->answersWithReading(Rule::AS_EACH_CHANNEL_DOES_TODAY, $facts);
                $oneRule = $this->answersWithReading(Rule::ONE_RULE, $facts);

                foreach (self::CHANNELS as $channel) {
                    if ($today[$channel] !== null) {
                        $this->assertSame($today[$channel], $oneRule[$channel], "{$channel} was loosened for {$method}");
                    }
                }
            }
        }
    }

    public function test_a_reading_the_platform_does_not_know_is_the_default(): void
    {
        $this->reading('whatever_an_operator_typed');

        $this->assertSame(Rule::AS_EACH_CHANNEL_DOES_TODAY, Rule::reading());
        $this->assertNull(Rule::refusalKey(channel: Rule::ADMIN_PANEL, facts: $this->facts(paymentMethod: 'paymob')));
    }

    public function test_today_three_of_the_five_channels_deliver_a_prepaid_order_the_gateway_never_captured(): void
    {
        $this->reading(Rule::AS_EACH_CHANNEL_DOES_TODAY);

        $delivered = [];
        foreach (self::CHANNELS as $channel) {
            $delivered[$channel] = $this->attemptThrough(channel: $channel, paymentMethod: 'paymob');
        }

        $this->assertSame([
            Rule::ADMIN_PANEL => 'delivered and paid',
            Rule::VENDOR_PANEL => 'confirmed and unpaid',
            Rule::SELLER_API_V2 => 'confirmed and unpaid',
            Rule::SELLER_API_V3 => 'delivered and paid',
            Rule::DELIVERY_MAN_APP => 'delivered and paid',
        ], $delivered, 'three channels book the order paid without the money');
    }

    public function test_under_one_rule_no_channel_delivers_a_prepaid_order_the_gateway_never_captured(): void
    {
        $this->reading(Rule::ONE_RULE);

        $delivered = [];
        foreach (self::CHANNELS as $channel) {
            $delivered[$channel] = $this->attemptThrough(channel: $channel, paymentMethod: 'paymob');
        }

        $this->assertSame(array_fill_keys(self::CHANNELS, 'confirmed and unpaid'), $delivered);
    }

    public function test_a_cash_on_delivery_order_is_delivered_under_both_readings_wherever_it_is_today(): void
    {
        $answers = [];
        foreach ([Rule::AS_EACH_CHANNEL_DOES_TODAY, Rule::ONE_RULE] as $reading) {
            $this->reading($reading);
            foreach (self::CHANNELS as $channel) {
                $answers[$reading][$channel] = $this->attemptThrough(channel: $channel, paymentMethod: 'cash_on_delivery');
            }
        }

        $this->assertSame([
            Rule::ADMIN_PANEL => 'delivered and paid',
            Rule::VENDOR_PANEL => 'delivered and paid',
            Rule::SELLER_API_V2 => 'confirmed and unpaid',
            Rule::SELLER_API_V3 => 'delivered and paid',
            Rule::DELIVERY_MAN_APP => 'delivered and paid',
        ], $answers[Rule::AS_EACH_CHANNEL_DOES_TODAY]);
        $this->assertSame($answers[Rule::AS_EACH_CHANNEL_DOES_TODAY], $answers[Rule::ONE_RULE], 'the one rule costs cash on delivery nothing');
    }

    /** Every channel that writes `delivered` asks the one reader, so a sixth cannot be added without answering the question. */
    public function test_exactly_the_five_channels_ask_the_reader(): void
    {
        $asking = [];
        foreach (explode("\n", trim((string) shell_exec('cd ' . escapeshellarg(base_path()) . " && git grep -l 'WhenADeliveryNeedsItsMoneyFirst::refusalKey' -- app"))) as $file) {
            if ($file !== '') {
                $asking[] = $file;
            }
        }
        sort($asking);

        $this->assertSame([
            'app/Http/Controllers/Admin/Order/OrderController.php',
            'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php',
            'app/Http/Controllers/RestAPI/v2/seller/OrderController.php',
            'app/Http/Controllers/RestAPI/v3/seller/OrderController.php',
            'app/Http/Controllers/Vendor/Order/OrderController.php',
        ], $asking);
    }

    /** @return array<string, string|null> */
    private function answersOf(DeliveryMoneyFacts $facts): array
    {
        $answers = [];
        foreach (self::CHANNELS as $channel) {
            $answers[$channel] = Rule::refusalKey(channel: $channel, facts: $facts);
        }

        return $answers;
    }

    /** @return array<string, string|null> */
    private function answersWithReading(string $reading, DeliveryMoneyFacts $facts): array
    {
        $this->reading($reading);

        return $this->answersOf($facts);
    }

    /** What the order reads after this channel has been asked to deliver it: the status and the payment status, in words. */
    private function attemptThrough(string $channel, string $paymentMethod): string
    {
        DB::table('orders')->where('id', self::ORDER)->delete();
        DB::table('order_transactions')->where('order_id', self::ORDER)->delete();
        $this->makeOrder(id: self::ORDER, attributes: [
            'order_status' => 'confirmed',
            'payment_status' => 'unpaid',
            'payment_method' => $paymentMethod,
            'seller_id' => self::SELLER_ID,
            'seller_is' => 'seller',
            'delivery_man_id' => self::DELIVERY_MAN_ID,
        ]);

        match ($channel) {
            Rule::ADMIN_PANEL => $this->deliverThroughAdminPanel(self::ORDER),
            Rule::VENDOR_PANEL => $this->deliverThroughVendorPanel(self::ORDER),
            Rule::SELLER_API_V2 => $this->deliverThroughSellerApiV2(self::ORDER),
            Rule::SELLER_API_V3 => $this->deliverThroughSellerApiV3OrderDetailStatus(self::ORDER),
            Rule::DELIVERY_MAN_APP => $this->deliverThroughDeliveryManApp(self::ORDER),
        };

        $order = DB::table('orders')->where('id', self::ORDER)->first();

        return $order->order_status . ' and ' . $order->payment_status;
    }
}
