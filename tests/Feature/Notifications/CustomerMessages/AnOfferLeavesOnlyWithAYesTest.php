<?php

namespace Tests\Feature\Notifications\CustomerMessages;

use App\Models\Product;
use App\Models\User;
use App\Services\CustomerMessages\MessageKind;
use App\Services\CustomerMessages\MessageRules;
use App\Services\Marketing\MarketingConsent;
use App\Services\Platform\Policy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A price that fell and an invitation to review are offers: they need the switch, the person's own yes, the hour and the highest number, and they only say what is true. */
class AnOfferLeavesOnlyWithAYesTest extends CustomerMessagesTestCase
{
    public function test_a_fall_is_told_to_whoever_wished_for_it_and_agreed_and_names_the_lowest_price_of_the_last_30_days(): void
    {
        $this->switchOn(MessageKind::PriceDrop);
        [$agreed, $silent] = [$this->aCustomerWhoLivesIn('SA'), $this->aCustomerWhoLivesIn('SA')];
        $this->agrees(customer: $agreed);
        $this->wish(1, $agreed, $silent);
        $this->priceWas(product: 1, price: 90, daysAgo: 12);
        $this->priceWas(product: 1, price: 140, daysAgo: 0);
        DB::table('products')->where('id', 1)->update(['unit_price' => 72]);

        $this->gather();
        $this->sendWhatIsWaiting();
        $this->gather();
        $this->sendWhatIsWaiting();

        $this->assertCount(1, $this->pushesTo($agreed));
        $said = $this->pushesTo($agreed)[0]['data'];
        $this->assertStringContainsString('72', $said['body']);
        $this->assertStringContainsString('90', $said['body'], 'the 140 of yesterday is not what it cost before');
        $this->assertStringNotContainsString('140', $said['body']);
        $this->assertSame([], $this->pushesTo($silent));
        $this->assertSame([], $this->emailsTo($silent));
        $this->assertSame('no_yes', $this->outcomeOf(MessageKind::PriceDrop, $silent)['reason']);
    }

    public function test_a_price_put_up_to_be_taken_down_is_not_a_fall_nor_is_one_smaller_than_the_shop_decided(): void
    {
        $this->switchOn(MessageKind::PriceDrop);
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->agrees(customer: $customer);
        $this->wish(1, $customer);
        $this->priceWas(product: 1, price: 100, daysAgo: 2);
        $this->priceWas(product: 1, price: 160, daysAgo: 0);

        $this->gather();
        $this->assertDatabaseCount('customer_messages', 0);

        DB::table('products')->where('id', 1)->update(['unit_price' => 95]);
        $this->gather();
        $this->assertDatabaseCount('customer_messages', 0);

        $this->decide([MessageRules::PRICE_SHARE => '5']);
        $this->gather();
        $this->assertDatabaseCount('customer_messages', 1);
    }

    public function test_an_offer_waits_for_the_hour_and_a_person_gets_no_more_than_the_highest_number(): void
    {
        $this->switchOn(MessageKind::PriceDrop);
        $this->decide([MessageRules::mostOf(MessageKind::PriceDrop) => '1']);
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->agrees(customer: $customer);
        $this->wish(1, $customer);
        $this->priceWas(product: 1, price: 200, daysAgo: 0);
        Carbon::setTestNow('2027-06-15 23:30:00');
        $this->gather();
        $this->sendWhatIsWaiting();
        $this->assertSame([], $this->pushesTo($customer));

        Carbon::setTestNow('2027-06-16 09:01:00');
        $this->sendWhatIsWaiting();
        $this->assertCount(1, $this->pushesTo($customer));

        Carbon::setTestNow('2027-06-18 12:00:00');
        $this->priceWas(product: 1, price: 100, daysAgo: 0);
        DB::table('products')->where('id', 1)->update(['unit_price' => 50]);
        $this->gather();
        $this->sendWhatIsWaiting();
        $this->assertCount(1, $this->pushesTo($customer), 'the week has had its one');
    }

    public function test_an_order_is_asked_about_once_some_days_after_it_arrived_and_not_when_it_was_reviewed_or_sent_back(): void
    {
        $this->giveReviewsAndLinesWhatAnInvitationReads();
        $this->switchOn(MessageKind::ReviewInvitation);
        [$happy, $reviewed, $sentBack] = [$this->aCustomerWhoLivesIn('SA'), $this->aCustomerWhoLivesIn('SA'), $this->aCustomerWhoLivesIn('SA')];
        foreach ([$happy, $reviewed, $sentBack] as $number => $customer) {
            $this->agrees(customer: $customer, channels: [MarketingConsent::CHANNEL_EMAIL]);
            $this->receivedAnOrder(order: 100010 + $number, customer: $customer, daysAgo: 8, refund: $customer === $sentBack ? 1 : 0);
        }
        DB::table('reviews')->insert(['customer_id' => $reviewed->id, 'product_id' => 1, 'rating' => 5, 'status' => 1]);

        $this->gather();
        $this->sendWhatIsWaiting();
        $this->gather();
        $this->sendWhatIsWaiting();

        $this->assertCount(1, $this->emailsTo($happy));
        $this->assertNotNull($this->unsubscribeLinkIn($this->emailsTo($happy)[0]->getHtmlBody()));
        $this->assertSame([], $this->emailsTo($reviewed));
        $this->assertSame([], $this->emailsTo($sentBack));
    }

    public function test_no_offer_leaves_while_nobody_is_asked_for_a_yes(): void
    {
        $this->switchOn(MessageKind::PriceDrop);
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->wish(1, $customer);
        $this->priceWas(product: 1, price: 200, daysAgo: 0);
        config(['marketing.consent.enabled' => false]);

        $this->gather();
        $this->sendWhatIsWaiting();

        $this->assertDatabaseCount('customer_messages', 0);
    }

    private function wish(int $product, User ...$customers): void
    {
        foreach ($customers as $customer) {
            DB::table('wishlists')->insert(['customer_id' => $customer->id, 'product_id' => $product]);
        }
    }

    /** The product was sold at this price until so many days ago. */
    private function priceWas(int $product, float $price, int $daysAgo): void
    {
        DB::table('product_price_changes')->insert([
            'product_id' => $product, 'previous_price' => $price, 'new_price' => Product::query()->withoutGlobalScopes()->whereKey($product)->value('unit_price'),
            'previous_discount' => 0, 'previous_discount_type' => 'flat', 'source' => 'admin_ui', 'created_at' => now()->subDays($daysAgo)->subMinutes(5),
        ]);
    }

    private function receivedAnOrder(int $order, User $customer, int $daysAgo, int $refund): void
    {
        $this->insertOrder($order, ['customer_id' => $customer->id, 'order_status' => 'delivered', 'order_amount' => 100, 'seller_id' => 1]);
        DB::table('order_details')->insert(['order_id' => $order, 'product_id' => 1, 'product_details' => json_encode(['name' => 'Paracetamol SA']), 'refund_request' => $refund]);
        DB::table('order_status_histories')->insert(['order_id' => $order, 'user_id' => 1, 'user_type' => 'admin', 'status' => 'delivered', 'created_at' => now()->subDays($daysAgo)]);
    }

    private function giveReviewsAndLinesWhatAnInvitationReads(): void
    {
        foreach (['reviews' => ['customer_id', 'delivery_man_id', 'product_id', 'rating', 'status'], 'order_details' => ['refund_request']] as $table => $columns) {
            $missing = array_filter($columns, static fn (string $column): bool => !Schema::hasColumn($table, $column));
            Schema::table($table, static function (Blueprint $blueprint) use ($missing): void {
                foreach ($missing as $column) {
                    $blueprint->integer($column)->nullable();
                }
            });
        }
    }

    public function test_the_page_keeps_the_switch_the_highest_number_and_the_channels(): void
    {
        $rules = app(Policy::class)->all(MessageRules::GROUP);
        $this->assertSame([], array_filter(MessageKind::cases(), static fn (MessageKind $kind): bool => (bool) $rules[MessageRules::switchOf($kind)]), 'every kind is off until somebody switches it on');

        $this->withoutMiddleware()->post(route('admin.customer-messages.update'), [
            MessageRules::switchOf(MessageKind::PriceDrop) => '1', MessageRules::mostOf(MessageKind::PriceDrop) => '3', MessageRules::CHANNELS => ['email'],
        ] + $rules)->assertSessionHasNoErrors()->assertRedirect();
        $this->app->forgetInstance(Policy::class);

        $kept = app(MessageRules::class);
        $this->assertTrue($kept->isOn(MessageKind::PriceDrop));
        $this->assertSame([3, ['email']], [$kept->most(MessageKind::PriceDrop), $kept->channelsOf(MessageKind::PriceDrop)]);
        $this->assertFalse($kept->isOn(MessageKind::ReviewInvitation));
    }
}
