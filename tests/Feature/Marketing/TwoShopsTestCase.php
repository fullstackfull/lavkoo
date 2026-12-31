<?php

namespace Tests\Feature\Marketing;

use App\Events\CustomerRegisteredViaReferralEvent;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\GuestMiddleware;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\NotificationTemplateMapping;
use App\Models\ReferralCustomer;
use App\Models\User;
use App\Services\ChatwootService;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Notification\NewsletterMarkets;
use App\Services\Retention\AbandonedCartService;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use ReflectionProperty;
use Symfony\Component\Mime\Email;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsMarketingConsentSchema;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\FakesThePushService;
use Tests\Support\RecordingChatwootService;

/**
 * A platform of two shops that both sell, for the tests of who may be written to by which of them: the Saudi shop, which is the default one, and
 * the Emirati one, each with one product, its own money and its own customers' answers. The consent switch is on, the forms ask, and every sender
 * of marketing to one person can be run here for one shop.
 *
 * The senders and the doors are the real ones: the console commands, the administrator's screen, the event of a registration, the customer's
 * account page. What stands in for the outside world is the mail transport, the WhatsApp client and Google's push service.
 */
abstract class TwoShopsTestCase extends ApiAddressTestCase
{
    use BuildsMarketingConsentSchema;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontLegalDocuments;
    use FakesThePushService;

    protected const REMINDER = 'the cart reminder';

    protected const WHATSAPP = 'the cart offer on WhatsApp';

    protected const REFERRAL = 'the push to a referrer';

    protected const NEWSLETTER = 'the newsletter';

    /** Every sender of marketing to one person, and the channel it writes on. */
    protected const SENDERS = [
        self::REMINDER => MarketingConsent::CHANNEL_EMAIL,
        self::WHATSAPP => MarketingConsent::CHANNEL_WHATSAPP,
        self::REFERRAL => MarketingConsent::CHANNEL_PUSH,
        self::NEWSLETTER => MarketingConsent::CHANNEL_EMAIL,
    ];

    /** The one product of each shop. */
    protected const PRODUCT_OF = ['SA' => 1, 'AE' => 2];

    /** The countries as an address spells them. */
    protected const NAME_OF = ['SA' => 'Saudi Arabia', 'AE' => 'United Arab Emirates', 'KW' => 'Kuwait'];

    protected const BRAND = 'Lavkoo';

    /** @var list<Email> every e-mail that left, as the mailer had rendered it */
    protected array $emails = [];

    protected RecordingChatwootService $whatsApp;

    protected NotificationTemplateMapping $template;

    private int $people = 0;

    private int $issues = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCartWorld();
        $this->seedTwoCountries();
        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');
        $this->runConsentMigration();
        $this->giveCustomersWhatAnAccountPageAndAPushRead();
        $this->buildTheReminderLedgerAndTheNewsletterList();
        $this->buildTheFootOfALetter();
        $this->buildAWhatsAppTemplateWithAPlaceForTheLink();
        $this->configureThePushService();
        $this->switchStorefrontsOn();
        $this->giveEachShopItsOwnMoney();
        $this->switchTheMarketingOn();
        $this->captureTheEmails();
        $this->withoutMiddleware([
            AdminMiddleware::class, ActivationCheckMiddleware::class, ModulePermissionMiddleware::class, MaintenanceModeMiddleware::class, GuestMiddleware::class,
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class,
            RecordAnalytics::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->serveNobody();
        app(NewsletterMarkets::class)->flush();

        parent::tearDown();
    }

    // ---- the people and their answers -----------------------------------------------------------------------------------------------

    /** A customer with a device, whose newest address is in this country. */
    protected function aCustomerWhoLivesIn(string $country): User
    {
        $number = str_pad((string) ++$this->people, 4, '0', STR_PAD_LEFT);
        $customer = $this->makeCustomer([
            'email' => "customer-{$number}@example.test",
            'phone' => "+96650000{$number}",
            'cm_firebase_token' => "device-{$number}",
        ]);
        $this->movesTo(customer: $customer, country: $country);

        return $customer;
    }

    protected function movesTo(User $customer, string $country): void
    {
        $this->makeLegacyAddress((int) $customer->id, overrides: ['country' => self::NAME_OF[$country], 'email' => (string) $customer->email]);
    }

    /**
     * Saves the account page of the app at this shop, with the box of these channels ticked and every other box shown and left empty.
     *
     * @param list<string> $ticked
     */
    protected function answersOnTheAccountPage(User $customer, string $shop, array $ticked): TestResponse
    {
        $boxes = app(MarketingConsentChoice::class)->apiAsk()['marketing_consent']['fields'];
        $answers = array_map(static fn (string $channel): string => in_array($channel, $ticked, true) ? '1' : '0', array_flip($boxes));

        return $this->askTheApi(fn (): TestResponse => $this->asCustomer($customer)->putJson('/api/v1/customer/update-profile', $answers + [
            'f_name' => $customer->f_name, 'l_name' => $customer->l_name, 'phone' => $customer->phone, 'email' => $customer->email,
        ], ['X-Storefront' => $shop]))->assertOk();
    }

    /** Asks the API as a web server does: most of its routes bind no shop, and in a console the shop a request names is not read. */
    protected function askTheApi(Closure $request): TestResponse
    {
        $console = new ReflectionProperty($this->app, 'isRunningInConsole');
        $console->setValue($this->app, false);

        try {
            return $request();
        } finally {
            $console->setValue($this->app, null);
            $this->serveNobody();
        }
    }

    /** Types an address into the newsletter box of this shop, signed in as this customer or as nobody. */
    protected function signsUpForTheNewsletter(string $email, string $shop, ?User $signedInAs = null): void
    {
        $this->app['auth']->forgetGuards();
        $visitor = $signedInAs === null ? $this : $this->actingAs($signedInAs, 'customer');
        $visitor->post(route('subscription'), ['subscription_email' => $email], ['X-Storefront' => $shop])->assertRedirect()->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->serveNobody();
    }

    // ---- the senders ----------------------------------------------------------------------------------------------------------------

    /** Gives these people what a sender of this shop writes about, and runs it once. */
    protected function send(string $sender, string $shop, User ...$customers): void
    {
        foreach ($customers as $customer) {
            match ($sender) {
                self::REMINDER, self::WHATSAPP => $this->abandonsACart($customer, $shop),
                self::NEWSLETTER => $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: $shop),
                self::REFERRAL => $this->somebodyUsesTheCodeOf(referrer: $customer, shop: $shop),
            };
        }

        match ($sender) {
            self::REMINDER => $this->runTheReminder(),
            self::WHATSAPP => $this->offerTheCartsOf(...$customers),
            self::NEWSLETTER => $this->sendTheNewsletterOf(shop: $shop),
            self::REFERRAL => null,
        };
    }

    /** How many messages of this sender's channel have reached this person. */
    protected function received(string $sender, User $customer): int
    {
        return count(match (self::SENDERS[$sender]) {
            MarketingConsent::CHANNEL_EMAIL => $this->emailsTo($customer),
            MarketingConsent::CHANNEL_WHATSAPP => $this->whatsAppMessagesTo($customer),
            MarketingConsent::CHANNEL_PUSH => $this->pushesTo($customer),
        });
    }

    /** One cart group, idle since eight hours, with a line of each of these shops in this order. */
    protected function abandonsACart(User $customer, string ...$shops): string
    {
        $group = 'group-' . $customer->id . '-' . implode('-', $shops);

        foreach ($shops as $shop) {
            $line = $this->cartRow(customerId: (int) $customer->id, productId: self::PRODUCT_OF[$shop], price: $shop === 'SA' ? 100 : 250, group: $group);
            DB::table('carts')->where('id', $line)->update(['name' => "Paracetamol {$shop}", 'updated_at' => now()->subHours(8)]);
        }

        return $group;
    }

    protected function runTheReminder(int $stage = 1): string
    {
        $this->serveNobody();
        // A later reminder is due a day after the one before it.
        DB::table('abandoned_cart_reminders')->where('stage', $stage - 1)->update(['sent_at' => now()->subHours(25)]);
        Artisan::call('cart:remind-abandoned', ['--stage' => $stage]);

        return Artisan::output();
    }

    protected function offerTheCartsOf(User ...$customers): TestResponse
    {
        $this->serveNobody();

        return $this->post(route('admin.integrations.cart-marketing.send'), [
            'mapping_id' => $this->template->id,
            'customer_ids' => array_map(static fn (User $customer): int => (int) $customer->id, $customers),
        ]);
    }

    /** Somebody registers at this shop with this person's referral code. */
    protected function somebodyUsesTheCodeOf(User $referrer, string $shop): ReferralCustomer
    {
        $referral = ReferralCustomer::unguarded(fn (): ReferralCustomer => ReferralCustomer::create([
            'user_id' => $this->aCustomerWhoLivesIn($shop)->id, 'ref_by' => $referrer->id, 'registered_notify' => 0,
        ]));
        $registered = new CustomerRegisteredViaReferralEvent(referralCustomer: $referral, referredBy: $referrer->refresh());
        $this->servedBy(shop: $shop, callback: static fn () => event($registered));

        return $referral->refresh();
    }

    protected function sendTheNewsletterOf(string $shop, ?string $issue = null): string
    {
        $this->serveNobody();
        $text = tempnam(sys_get_temp_dir(), 'issue');
        file_put_contents($text, "The first paragraph.\n\nThe second paragraph.");

        try {
            Artisan::call('newsletter:send', [
                'issue' => $issue ?? 'issue-' . ++$this->issues,
                '--market' => $shop,
                '--subject' => 'News of the month',
                '--text' => $text,
                '--send' => true,
            ]);
        } finally {
            unlink($text);
        }

        return Artisan::output();
    }

    // ---- what reached a person ------------------------------------------------------------------------------------------------------

    /** @return list<Email> */
    protected function emailsTo(User|string $recipient): array
    {
        $address = $recipient instanceof User ? (string) $recipient->email : $recipient;

        return array_values(array_filter($this->emails, static fn (Email $email): bool => $email->getTo()[0]->getAddress() === $address));
    }

    /** @return list<array<string, mixed>> */
    protected function whatsAppMessagesTo(User $customer): array
    {
        return array_values(array_filter($this->whatsApp->sent, static fn (array $message): bool => $message['phone'] === $customer->phone));
    }

    /** @return list<array<string, mixed>> */
    protected function pushesTo(User $customer): array
    {
        $messages = array_map(static fn (Request $push): array => $push->data()['message'], $this->pushesSent());

        return array_values(array_filter($messages, static fn (array $message): bool => ($message['token'] ?? null) === $customer->cm_firebase_token));
    }

    /** The unsubscribe link printed in this text, as a mail client or a phone would open it. */
    protected function unsubscribeLinkIn(string $text): ?string
    {
        $address = preg_quote(route(MarketingUnsubscribeLink::ROUTE, ['token' => 'TOKEN']), '~');

        $link = '~' . str_replace('TOKEN', '[A-Za-z0-9_-]+', $address) . '\?signature=[0-9a-f]+~';

        return preg_match($link, html_entity_decode($text), $found) === 1 ? $found[0] : null;
    }

    // ---- the world ------------------------------------------------------------------------------------------------------------------

    protected function setMarketPolicy(string $market, string $policy): void
    {
        config(["marketing.consent.policies.{$market}" => $policy]);
    }

    protected function servedBy(string $shop, Closure $callback): mixed
    {
        return StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: $shop)->serve(callback: $callback);
    }

    /** What a request bound is gone when the request is: a console command and an administrator's screen serve no shop. */
    protected function serveNobody(): void
    {
        app()->forgetInstance(StorefrontContext::class);
        StorefrontCatalog::flush();
    }

    private function switchTheMarketingOn(): void
    {
        config([
            'marketing.consent.enabled' => true,
            'marketing.consent.ask_on_the_forms' => true,
            'marketing.newsletter.enabled' => true,
        ]);
        DB::table('business_settings')->insert([
            ['type' => AbandonedCartService::SETTING_ENABLED, 'value' => '1'],
            ['type' => 'company_name', 'value' => self::BRAND],
            ['type' => 'language', 'value' => json_encode([
                ['id' => 1, 'name' => 'english', 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true],
                ['id' => 2, 'name' => 'arabic', 'direction' => 'rtl', 'code' => 'ae', 'status' => 1, 'default' => false],
            ])],
        ]);
        clearWebConfigCacheKeys();
    }

    private function giveEachShopItsOwnMoney(): void
    {
        DB::table('currencies')->insert(['name' => 'UAE Dirham', 'symbol' => 'AED', 'code' => 'AED', 'exchange_rate' => 3.6725, 'status' => 1]);
        config(['gcc.storefronts.currency.enabled' => true]);
        Cache::forget('active_currency_list');
        clearWebConfigCacheKeys();
    }

    private function captureTheEmails(): void
    {
        Event::listen(MessageSending::class, function (MessageSending $sending): void {
            $this->emails[] = $sending->message;
        });
    }

    /** The columns of `users` that the account page writes and that a push reads, which the address world does not infer. */
    private function giveCustomersWhatAnAccountPageAndAPushRead(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('image')->nullable();
            $table->boolean('is_phone_verified')->default(false);
            $table->boolean('is_email_verified')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('email_verification_token')->nullable();
            $table->integer('referred_by')->nullable();
            $table->string('app_language')->nullable();
            $table->string('cm_firebase_token')->nullable();
        });
        Schema::table('referral_customers', static function (Blueprint $table): void {
            $table->boolean('registered_notify')->default(false);
        });
    }

    private function buildTheReminderLedgerAndTheNewsletterList(): void
    {
        Schema::create('subscriptions', static function (Blueprint $table): void {
            $table->id();
            $table->string('email')->nullable();
            $table->timestamps();
        });

        foreach ([
            '2027_02_08_100000_create_abandoned_cart_reminders_table.php',
            '2027_06_01_100100_say_how_a_cart_reminder_went_and_in_which_money.php',
            '2026_12_31_100000_add_storefront_country_to_subscriptions.php',
            '2027_02_21_164500_create_newsletter_deliveries_table.php',
        ] as $migration) {
            (require database_path("migrations/{$migration}"))->up();
        }
        app(NewsletterMarkets::class)->flush();
    }

    private function buildAWhatsAppTemplateWithAPlaceForTheLink(): void
    {
        Schema::create('notification_template_mappings', static function (Blueprint $table): void {
            $table->id();
            $table->string('provider');
            $table->string('template_name');
            $table->string('template_language');
            $table->string('template_category')->nullable();
            $table->string('event')->nullable();
            $table->string('event_condition')->nullable();
            $table->string('recipient_field')->nullable();
            $table->text('variable_mapping')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });

        $this->template = NotificationTemplateMapping::create([
            'provider' => 'chatwoot', 'template_name' => 'cart_offer', 'template_language' => 'en', 'template_category' => 'MARKETING',
            'event' => 'cart_marketing', 'enabled' => true,
            'variable_mapping' => ['1' => 'customer.full_name', '2' => 'cart.items_count', '3' => MarketingUnsubscribeLink::TEMPLATE_FIELD],
        ]);
        $this->whatsApp = new RecordingChatwootService();
        $this->whatsApp->approvedText = 'Hello {{1}}, {{2}} items wait in your cart. To stop these messages: {{3}}';
        $this->app->instance(ChatwootService::class, $this->whatsApp);
    }
}
