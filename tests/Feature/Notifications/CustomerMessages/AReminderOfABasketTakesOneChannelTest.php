<?php

namespace Tests\Feature\Notifications\CustomerMessages;

use App\Models\AbandonedCartReminder;
use App\Models\NotificationTemplateMapping;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Retention\AbandonedCartService;
use App\Services\Retention\CartReminderChannels;
use App\Services\Retention\RecoveredCarts;
use Illuminate\Support\Facades\DB;

class AReminderOfABasketTakesOneChannelTest extends CustomerMessagesTestCase
{
    public function test_the_phone_is_told_first_and_opens_the_basket_and_no_letter_follows(): void
    {
        $this->sendsBy(MarketingConsent::CHANNEL_PUSH, MarketingConsent::CHANNEL_EMAIL);
        $agreed = $this->aCustomerWhoLivesIn(country: 'SA');
        $this->agrees(customer: $agreed);
        $onlyToLetters = $this->aCustomerWhoLivesIn(country: 'SA');
        $this->agrees(customer: $onlyToLetters, channels: [MarketingConsent::CHANNEL_EMAIL]);
        $silent = $this->aCustomerWhoLivesIn(country: 'SA');
        foreach ([$agreed, $onlyToLetters, $silent] as $customer) {
            $this->abandonsACart($customer, 'SA');
        }

        $this->runTheReminder();

        $said = $this->pushesTo($agreed)[0]['data'];
        $this->assertSame(['notification', 'cart', 'SA'], [$said['type'], $said['opens'], $said['storefront']]);
        $this->assertCount(0, $this->emailsTo($agreed));
        $this->assertCount(0, $this->pushesTo($onlyToLetters));
        $this->assertCount(1, $this->emailsTo($onlyToLetters));
        $this->assertSame([[], []], [$this->pushesTo($silent), $this->emailsTo($silent)]);
        $this->assertSame(2, AbandonedCartReminder::query()->count());

        $this->getJson($said['told_when_opened'])->assertNoContent();
        $this->assertNotNull(AbandonedCartReminder::query()->where('customer_id', $agreed->id)->sole()->clicked_at);
    }

    public function test_somebody_without_an_e_mail_address_is_reminded_by_whatsapp_with_a_way_out(): void
    {
        NotificationTemplateMapping::create([
            'provider' => 'chatwoot', 'template_name' => 'left_basket', 'template_language' => 'en', 'template_category' => 'MARKETING', 'event' => 'abandoned_cart', 'enabled' => true,
            'variable_mapping' => ['1' => 'customer.f_name', '2' => 'message.link', '3' => MarketingUnsubscribeLink::TEMPLATE_FIELD],
        ]);
        $this->sendsBy(MarketingConsent::CHANNEL_EMAIL, MarketingConsent::CHANNEL_WHATSAPP);
        $customer = $this->aCustomerWhoLivesIn(country: 'SA');
        $this->agrees(customer: $customer);
        User::query()->whereKey($customer->id)->update(['email' => null]);
        $this->abandonsACart($customer, 'SA');

        $this->runTheReminder();

        $message = $this->whatsAppMessagesTo($customer)[0];
        $this->assertNotNull($this->unsubscribeLinkIn($message['bodyParams']['3'] ?? json_encode($message, JSON_UNESCAPED_SLASHES)));
        $this->assertSame(MarketingConsent::CHANNEL_WHATSAPP, AbandonedCartReminder::query()->sole()->channel);
    }

    public function test_the_second_reminder_waits_for_the_first_and_nobody_gets_more_than_the_highest_number(): void
    {
        $this->decide([AbandonedCartService::SETTING_MOST => '1']);
        $customer = $this->aCustomerWhoLivesIn(country: 'SA');
        $this->agrees(customer: $customer);
        $this->abandonsACart($customer, 'SA');

        $this->artisan('cart:remind-abandoned', ['--stage' => 2]);
        $this->assertSame(0, AbandonedCartReminder::query()->count(), 'there is no second without a first');
        $this->artisan('cart:remind-abandoned');
        $this->artisan('cart:remind-abandoned', ['--stage' => 2]);
        $this->assertCount(1, $this->emailsTo($customer), 'the second waits a day');
        $this->runTheReminder(stage: 2);
        $this->assertCount(1, $this->emailsTo($customer), 'one in seven days is enough');

        $this->decide([AbandonedCartService::SETTING_MOST => '0']);
        $this->runTheReminder(stage: 2);
        $this->assertCount(2, $this->emailsTo($customer));
    }

    /** Four carts by hand: one reminded twice and bought after a click (120 SAR), one bought without a click (80 SAR), one of the other shop after a click (300 AED), one never bought. */
    public function test_the_figures_count_carts_and_keep_each_money_apart(): void
    {
        $this->reminded(cart: 'a', stage: 1, value: 100, currency: 'SAR', clicked: true, bought: true);
        $this->reminded(cart: 'a', stage: 2, value: 120, currency: 'SAR', clicked: false, bought: true);
        $this->reminded(cart: 'b', stage: 1, value: 80, currency: 'SAR', clicked: false, bought: true);
        $this->reminded(cart: 'c', stage: 1, value: 300, currency: 'AED', clicked: true, bought: true);
        $this->reminded(cart: 'd', stage: 1, value: 50, currency: 'SAR', clicked: true, bought: false);

        $figures = app(RecoveredCarts::class)->figures();

        $this->assertSame([5, 4, 3, 2, 1], [$figures['reminders'], $figures['carts'], $figures['clicked'], $figures['after_a_click'], $figures['anyway']]);
        $this->assertSame(['AED' => ['after_a_click' => 300.0, 'anyway' => 0.0], 'SAR' => ['after_a_click' => 120.0, 'anyway' => 80.0]], $figures['worth']);
    }

    private function reminded(string $cart, int $stage, float $value, string $currency, bool $clicked, bool $bought): void
    {
        DB::table('abandoned_cart_reminders')->insert([
            'cart_group_id' => $cart, 'email' => 'x@example.test', 'stage' => $stage, 'cart_value' => $value, 'currency' => $currency, 'sent_at' => now()->subDays(3),
            'clicked_at' => $clicked ? now()->subDays(2) : null, 'recovered_at' => $bought ? now()->subDay() : null,
        ]);
    }

    private function sendsBy(string ...$channels): void
    {
        $this->decide([CartReminderChannels::SETTING => json_encode($channels)]);
    }
}
