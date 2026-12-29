<?php

namespace Tests\Feature\Marketing;

use App\Models\AbandonedCartReminder;
use App\Models\CustomerMarketingConsent;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Notification\LetterLook;
use App\Services\Retention\AbandonedCartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\Support\BuildsNotificationProfiles;

/**
 * Two criteria, each word of them, on a platform of two shops:
 *
 *  - a:734 "Abandoned-cart reminders, newsletters and cart-marketing sends skip a customer without consent for that storefront and carry an
 *    unsubscribe link";
 *  - i:181 "A marketing send is skipped for a customer with no consent for that store and channel".
 *
 * THAT STOREFRONT is the shop the message speaks for: the one whose products are in the cart, the one a sign-up came through, the one a
 * referral code was used at. So the person of every case here lives in the country of the OTHER shop, and what decides is what they answered at
 * the shop that writes. The answers are given on the real account page and the messages are made by the real senders.
 *
 * What else belongs to the same shop is asserted with it: the subject, the name, the money, the link into the shop, the account the message
 * leaves through, and the link that stops it.
 */
class AMarketingMessageNeedsTheConsentOfItsOwnShopTest extends TwoShopsTestCase
{
    use BuildsNotificationProfiles;

    /** What each shop calls itself, and the money and the product it writes about. */
    private const SHOPS = [
        'SA' => ['name' => 'Lavkoo Saudi Arabia', 'price' => '100.00SAR', 'product' => 'Paracetamol SA'],
        'AE' => ['name' => 'Lavkoo United Arab Emirates', 'price' => '250.00AED', 'product' => 'Paracetamol AE'],
    ];

    /** @var array<string, string> each shop, and the one a message of it is not about */
    private const OTHER_SHOP = ['SA' => 'AE', 'AE' => 'SA'];

    /** @return array<string, array{string}> */
    public static function everySender(): array
    {
        return array_combine(array_keys(self::SENDERS), array_map(static fn (string $sender): array => [$sender], array_keys(self::SENDERS)));
    }

    // ---- skipped, or written to, by the shop the message speaks for -------------------------------------------------------------------

    /** Three people for each shop: who agreed there and lives elsewhere, who agreed elsewhere, and who agreed there to every channel but this one. */
    #[DataProvider('everySender')]
    public function test_a_shop_writes_to_who_agreed_to_hear_from_it_on_that_channel_and_to_nobody_else(string $sender): void
    {
        $channel = self::SENDERS[$sender];

        foreach (self::OTHER_SHOP as $shop => $otherShop) {
            $agreedHere = $this->aCustomerWhoLivesIn($otherShop);
            $agreedElsewhere = $this->aCustomerWhoLivesIn($otherShop);
            $agreedToTheOtherChannels = $this->aCustomerWhoLivesIn($shop);
            $this->answersOnTheAccountPage(customer: $agreedHere, shop: $shop, ticked: [$channel]);
            $this->answersOnTheAccountPage(customer: $agreedElsewhere, shop: $otherShop, ticked: MarketingConsent::CHANNELS);
            $this->answersOnTheAccountPage(customer: $agreedToTheOtherChannels, shop: $shop, ticked: array_diff(MarketingConsent::CHANNELS, [$channel]));

            $this->send($sender, $shop, $agreedHere, $agreedElsewhere, $agreedToTheOtherChannels);

            foreach ([
                "agreed there and lives in {$otherShop}" => [$agreedHere, 1],
                "agreed in {$otherShop} and lives there" => [$agreedElsewhere, 0],
                'agreed to other channels of it' => [$agreedToTheOtherChannels, 0],
            ] as $who => [$customer, $messages]) {
                $this->assertSame($messages, $this->received(sender: $sender, customer: $customer), "{$sender} of {$shop}, to who {$who}");
            }
        }
    }

    /** A no at one shop is that shop's: it does not silence the other, even where nobody has to agree first. */
    #[DataProvider('everySender')]
    public function test_a_refusal_is_the_shops_it_was_said_to(string $sender): void
    {
        foreach (self::OTHER_SHOP as $shop => $otherShop) {
            $this->setMarketPolicy(market: $shop, policy: MarketingConsent::POLICY_OPT_OUT);
            $this->setMarketPolicy(market: $otherShop, policy: MarketingConsent::POLICY_OPT_OUT);
            $customer = $this->aCustomerWhoLivesIn($otherShop);
            $this->answersOnTheAccountPage(customer: $customer, shop: $otherShop, ticked: []);

            $this->send($sender, $otherShop, $customer);
            $this->assertSame(0, $this->received(sender: $sender, customer: $customer), "{$otherShop} was refused");

            $this->send($sender, $shop, $customer);
            $this->assertSame(1, $this->received(sender: $sender, customer: $customer), "{$shop} was not");
        }
    }

    /** A visitor's cart is the shop's as well, whatever country the visitor typed as the address at its checkout. */
    public function test_a_guests_cart_is_judged_by_the_shop_it_was_filled_at(): void
    {
        DB::table('business_settings')->insert(['type' => AbandonedCartService::SETTING_INCLUDE_GUESTS, 'value' => '1']);
        clearWebConfigCacheKeys();
        $this->setMarketPolicy(market: 'AE', policy: MarketingConsent::POLICY_OPT_OUT);

        foreach (['SA' => 'AE', 'AE' => 'SA'] as $shop => $country) {
            $guestId = 9000 + self::PRODUCT_OF[$shop];
            ShippingAddress::create([
                'customer_id' => $guestId,
                'is_guest' => true,
                'country' => self::NAME_OF[$country],
                'email' => "guest-of-{$shop}@example.test",
            ]);
            DB::table('carts')->insert([
                'customer_id' => $guestId, 'is_guest' => true, 'cart_group_id' => "guest-{$shop}", 'product_id' => self::PRODUCT_OF[$shop], 'quantity' => 1,
                'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now()->subHours(8), 'updated_at' => now()->subHours(8),
            ]);
        }

        $this->runTheReminder();

        $this->assertCount(1, $this->emailsTo('guest-of-AE@example.test'), 'nobody has to agree first at the Emirati shop');
        $this->assertCount(0, $this->emailsTo('guest-of-SA@example.test'), 'and everybody has to at the Saudi one');
    }

    /** Nothing names the shop of a cart whose products belong to none, so the address of its owner is the last thing left that does. */
    public function test_the_address_decides_only_about_a_cart_whose_products_belong_to_no_shop(): void
    {
        $this->seedAProductOfNoCountry();
        $agreedWhereTheyLive = $this->aCustomerWhoLivesIn('AE');
        $agreedElsewhere = $this->aCustomerWhoLivesIn('AE');
        $this->answersOnTheAccountPage(customer: $agreedWhereTheyLive, shop: 'AE', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->answersOnTheAccountPage(customer: $agreedElsewhere, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);

        foreach ([$agreedWhereTheyLive, $agreedElsewhere] as $customer) {
            $line = $this->cartRow(customerId: (int) $customer->id, productId: 3, price: 100);
            DB::table('carts')->where('id', $line)->update(['updated_at' => now()->subHours(8)]);
        }
        $this->runTheReminder();

        $this->assertCount(1, $this->emailsTo($agreedWhereTheyLive));
        $this->assertCount(0, $this->emailsTo($agreedElsewhere));
    }

    // ---- one message, one shop --------------------------------------------------------------------------------------------------------

    public function test_a_reminder_names_its_own_shop_and_nothing_of_the_other(): void
    {
        foreach (self::SHOPS as $shop => $own) {
            $customer = $this->aCustomerWhoLivesIn(self::OTHER_SHOP[$shop]);
            $this->answersOnTheAccountPage(customer: $customer, shop: $shop, ticked: [MarketingConsent::CHANNEL_EMAIL]);
            $group = $this->abandonsACart($customer, 'SA', 'AE');

            $this->runTheReminder();

            [$email] = $this->emailsTo($customer);
            $body = $this->bodyOf($email);
            $this->assertStringEndsWith(" - {$own['name']}", (string) $email->getSubject());
            foreach ([$this->nameAtTheFoot(shop: $own['name']), $own['product'], $own['price']] as $itsOwn) {
                $this->assertStringContainsString($itsOwn, $body);
            }
            $this->assertStringNotContainsString(self::SHOPS[self::OTHER_SHOP[$shop]]['product'], $body, 'the product of a shop nobody agreed to');

            $reminder = AbandonedCartReminder::query()->where('cart_group_id', $group)->sole();
            $recovery = $this->linkIn(body: $body, route: route('cart.recover', ['reminder' => $reminder->id]));
            $this->assertTrue(URL::hasValidSignature(Request::create($recovery)));
            $this->assertStringContainsString("storefront={$shop}", $recovery);
            $link = (string) $this->unsubscribeLinkIn($body);
            $this->assertTheLinkStops(link: $link, customer: $customer, shop: $shop, channel: MarketingConsent::CHANNEL_EMAIL);
        }
    }

    public function test_a_newsletter_names_its_own_shop(): void
    {
        foreach (self::SHOPS as $shop => $own) {
            $customer = $this->aCustomerWhoLivesIn(self::OTHER_SHOP[$shop]);
            $this->answersOnTheAccountPage(customer: $customer, shop: $shop, ticked: [MarketingConsent::CHANNEL_EMAIL]);

            $this->send(self::NEWSLETTER, $shop, $customer);

            [$email] = $this->emailsTo($customer);
            $body = $this->bodyOf($email);
            $this->assertSame("News of the month - {$own['name']}", $email->getSubject());
            $this->assertStringContainsString($this->nameAtTheFoot(shop: $own['name']), $body);
            $this->assertStringContainsString(route('home', ['storefront' => $shop]), $body);
            $link = (string) $this->unsubscribeLinkIn($body);
            $this->assertTheLinkStops(link: $link, customer: $customer, shop: $shop, channel: MarketingConsent::CHANNEL_EMAIL);
        }
    }

    public function test_a_whatsapp_offer_is_about_the_carts_of_its_own_shop(): void
    {
        foreach (array_keys(self::SHOPS) as $shop) {
            $customer = $this->aCustomerWhoLivesIn(self::OTHER_SHOP[$shop]);
            $this->answersOnTheAccountPage(customer: $customer, shop: $shop, ticked: [MarketingConsent::CHANNEL_WHATSAPP]);
            $this->abandonsACart($customer, 'SA', 'AE');

            $this->offerTheCartsOf($customer);

            [$message] = $this->whatsAppMessagesTo($customer);
            $this->assertSame('1', $message['bodyParams']['2'], 'the lines of the other shop are not in the figure');
            $link = (string) $this->unsubscribeLinkIn($message['content']);
            $this->assertTheLinkStops(link: $link, customer: $customer, shop: $shop, channel: MarketingConsent::CHANNEL_WHATSAPP);
        }
    }

    /** A cart of two shops is reminded once, about the first of them that may write: the ledger holds one row per cart and stage. */
    public function test_a_cart_of_two_shops_that_were_both_agreed_to_is_one_message_about_the_first(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        foreach (['SA', 'AE'] as $shop) {
            $this->answersOnTheAccountPage(customer: $customer, shop: $shop, ticked: [MarketingConsent::CHANNEL_EMAIL]);
        }
        $this->abandonsACart($customer, 'AE', 'SA');

        $this->runTheReminder();
        $this->runTheReminder();

        $emails = $this->emailsTo($customer);
        $this->assertCount(1, $emails);
        $this->assertStringEndsWith(' - Lavkoo United Arab Emirates', (string) $emails[0]->getSubject());
        $this->assertStringNotContainsString('Paracetamol SA', $this->bodyOf($emails[0]));
    }

    /** m:780, for the marketing e-mails: the sender, the language and the currency of the shop that writes. */
    public function test_a_marketing_email_leaves_through_its_shops_account_in_its_language_and_money(): void
    {
        config(['gcc.storefronts.language.by_country.AE' => 'ae', 'mail.from.address' => 'noreply@platform.example']);
        $this->buildNotificationProfilesTable();
        $this->switchNotificationProfilesOn();
        $account = ['driver' => 'array', 'host' => 'smtp.ae.example', 'from_address' => 'news@ae.example'];
        $this->giveMarketItsOwnAccount(channel: 'mail', country: 'AE', settings: $account);
        $customer = $this->aCustomerWhoLivesIn('SA');
        foreach (['SA', 'AE'] as $shop) {
            $this->answersOnTheAccountPage(customer: $customer, shop: $shop, ticked: [MarketingConsent::CHANNEL_EMAIL]);
        }

        foreach ([self::REMINDER, self::NEWSLETTER] as $sender) {
            $this->emails = [];
            $this->send($sender, 'AE', $customer);
            $this->send($sender, 'SA', $customer);

            [$emirati, $saudi] = $this->emailsTo($customer);
            $this->assertSame('news@ae.example', $emirati->getFrom()[0]->getAddress(), $sender);
            $this->assertSame('noreply@platform.example', $saudi->getFrom()[0]->getAddress(), "{$sender}: the next message is the next shop's");
            $this->assertStringContainsString($this->inTheLanguage('ae', 'stop_offers_and_news_by_email'), $this->bodyOf($emirati), $sender);
            $this->assertStringContainsString($this->inTheLanguage('en', 'stop_offers_and_news_by_email'), $this->bodyOf($saudi), $sender);
        }

        $this->dropNotificationProfilesTable();
    }

    // ---- reading what was sent --------------------------------------------------------------------------------------------------------

    private function bodyOf(Email $email): string
    {
        return html_entity_decode((string) $email->getHtmlBody());
    }

    private function linkIn(string $body, string $route): string
    {
        $this->assertSame(1, preg_match('~' . preg_quote($route, '~') . '[^"\s]*~', $body, $found), 'the message has no such link');

        return $found[0];
    }

    /** The link works, and withdraws this channel at this shop and nothing else. */
    private function assertTheLinkStops(string $link, User $customer, string $shop, string $channel): void
    {
        $said = MarketingUnsubscribeLink::read(token: basename((string) parse_url($link, PHP_URL_PATH)));
        $this->assertSame([$shop, $channel], [$said['market'] ?? null, $said['channel'] ?? null]);

        $this->get($link)->assertOk();
        $this->serveNobody();

        $withdrawn = CustomerMarketingConsent::query()
            ->where(['customer_id' => $customer->id, 'source' => MarketingConsent::SOURCE_UNSUBSCRIBE_LINK])
            ->get(['market', 'channel', 'purpose', 'decision']);
        $this->assertSame([$shop], $withdrawn->pluck('market')->unique()->values()->all());
        $this->assertSame([$channel], $withdrawn->pluck('channel')->unique()->values()->all());
        $this->assertSame([CustomerMarketingConsent::DECISION_WITHDRAWN], $withdrawn->pluck('decision')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(MarketingConsent::PURPOSES, $withdrawn->pluck('purpose')->unique()->all());
    }

    private function inTheLanguage(string $locale, string $key): string
    {
        return (include base_path("resources/lang/{$locale}/new-messages.php"))[$key];
    }

    private function nameAtTheFoot(string $shop): string
    {
        return '<div ' . LetterLook::of(part: 'foot-name') . ">{$shop}</div>";
    }
}
