<?php

namespace Tests\Feature\Queue;

use App\Events\CustomerStatusUpdateEvent;
use App\Events\MaintenanceModeNotificationEvent;
use App\Listeners\CustomerStatusUpdateListener;
use App\Listeners\MaintenanceModeNotificationListener;
use App\Mail\SendMail;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontPushTopics;
use App\Services\Storefront\StorefrontResolver;
use App\Traits\EmailTemplateTrait;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FakesThePushService;

/**
 * M-504's last clause, for the two LISTENERS that declare `no market of its own`: `MaintenanceModeNotificationListener` and
 * `CustomerStatusUpdateListener`.
 *
 * `EveryQueuedClassDeclaresItsMarketTest` proves the WIRING -- that neither binds a market. It says nothing about whether they are RIGHT
 * not to, and both reasons are prose. M-504 has been held at CODED by exactly that: the four such classes are "DECLARED to need none, not
 * proved to". `RebuildProductSearchIndex` is proved in {@see TheSearchIndexRebuildReachesEveryMarketTest}; `DrainStockEvents` is the one
 * still named on the card, because its proof needs the sales-channel outbox and its pools, and it is also the one whose market question is
 * already answered in CODE rather than in prose -- `StockEventDrain::poolsOf()` reads `PoolMarket::ofProduct()` per event and builds one
 * pool key per market, so the drain is market-AWARE and binds none.
 *
 * The two claims here are different in kind, and each is proved in the way its own claim allows:
 *
 *   - The maintenance announcement claims it is ONE announcement reaching every country, and that a market's own maintenance would be a
 *     DIFFERENT announcement with a topic of its own. Both halves are driven: the push leaves for the platform topic with a market in
 *     force, and the per-market topic is shown to exist and to be a different string -- so the listener is not using the platform topic
 *     for want of anywhere else to send.
 *   - The customer notice claims there is NOTHING to bind, because a customer is one identity across every country (GCC-13) and their
 *     account carries no market. That is a fact about the schema and is asserted as one, so the day customers get a market column this
 *     goes red -- which is exactly the day the declaration must be re-read.
 */
class TheTwoListenersThatDeclareNoMarketAreAskedToProveItTest extends ApiAddressTestCase
{
    use FakesThePushService;

    protected function setUp(): void
    {
        parent::setUp();

        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        StorefrontCatalog::flush();
    }

    protected function tearDown(): void
    {
        app()->forgetInstance(StorefrontContext::class);

        parent::tearDown();
    }

    /** The market the queue middleware puts in force for a class that carries one, bound here by hand for a class that does not. */
    private function theMarketInForceIs(string $country): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: $country));
    }

    // ---- MaintenanceModeNotificationListener --------------------------------------------------------------------

    public function test_the_platform_maintenance_announcement_goes_to_the_platform_topic_while_a_market_is_in_force(): void
    {
        $this->configureThePushService();
        $this->theMarketInForceIs('KW');

        (new MaintenanceModeNotificationListener())->handle(new MaintenanceModeNotificationEvent(data: [
            'topic' => StorefrontPushTopics::CUSTOMER_MAINTENANCE,
            'title' => 'Maintenance',
            'description' => 'The platform is down for maintenance.',
            'type' => 'maintenance',
        ]));

        $sent = $this->pushesSent();

        $this->assertCount(1, $sent, 'the platform maintenance announcement was not sent at all');
        $this->assertSame(
            StorefrontPushTopics::CUSTOMER_MAINTENANCE,
            data_get($sent[0]->data(), 'message.topic'),
            'the announcement was narrowed to the market in force, so every country that was not serving that request was never told',
        );
    }

    /**
     * The control: a market's own maintenance topic EXISTS and is a different string. Without this the case above would pass just as well
     * on a platform that has no per-market topic at all, where "not narrowed" would be the only thing possible rather than a choice.
     */
    public function test_a_markets_own_maintenance_topic_exists_and_is_not_the_platform_one(): void
    {
        $marketsOwn = StorefrontPushTopics::customerMaintenance('KW');

        $this->assertNotNull($marketsOwn, 'there is no per-market maintenance topic, so the declaration has nothing to contrast with');
        $this->assertNotSame(StorefrontPushTopics::CUSTOMER_MAINTENANCE, $marketsOwn);
        $this->assertSame(StorefrontPushTopics::SELLER_MAINTENANCE, 'maintenance_mode_start_vendor', 'the seller half of the same announcement');
    }

    // ---- CustomerStatusUpdateListener ---------------------------------------------------------------------------

    /**
     * The declaration's own reason for having no market to bind: "A customer is one identity across every country (GCC-13), so their
     * account carries no market to read either: there is nothing to bind."
     *
     * Sellers, products, orders, coupons, themes and a dozen other tables carry `storefront_country`; `users` does not, and the control
     * below is a table that does, so a renamed constant cannot make this pass by looking for a column nobody has.
     */
    public function test_a_customer_carries_no_market_so_their_notice_has_none_to_bind(): void
    {
        $this->assertFalse(
            Schema::hasColumn('users', StorefrontCatalog::COLUMN),
            'customers now carry a market, so "there is nothing to bind" is no longer true: re-read the declaration',
        );

        $this->assertStringContainsString(
            StorefrontCatalog::COLUMN,
            (string) file_get_contents(database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php')),
            'the column name this test looks for is not the one the market-owning tables use, so its answer about users means nothing',
        );
    }

    /** The recipient is the one the event names, whichever market the worker happens to have in force when it runs. */
    public function test_the_notice_reaches_the_customer_the_event_names_whatever_market_is_in_force(): void
    {
        $this->theEmailTemplateTheListenerReads();
        $recipients = [];

        foreach (['KW', 'SA'] as $market) {
            Mail::fake();
            $this->theMarketInForceIs($market);

            (new CustomerStatusUpdateListener())->handle(new CustomerStatusUpdateEvent(
                email: 'blocked.customer@example.test',
                data: ['userType' => 'customer', 'templateName' => 'customer-status-update', 'status' => 0, 'subject' => 'Your account'],
            ));

            $recipients[$market] = Mail::sent(SendMail::class)
                ->flatMap(static fn (SendMail $mail): array => array_column($mail->to, 'address'))
                ->all();
        }

        $this->assertSame(['blocked.customer@example.test'], $recipients['KW'], 'the notice did not reach the customer the event named');
        $this->assertSame($recipients['KW'], $recipients['SA'], 'the market in force changed who was written to, which is the thing this class is declared not to do');
    }

    /**
     * And the language is the RECIPIENT's rather than the market in force, which is the rest of the declaration. Read from the one call
     * that decides it: `sendingMail()` wraps every send in `MessageLanguage::asTheRecipientReads`, so a listener using that trait cannot
     * write in the worker's language by accident. A source read, and it says so: what it pins is that this listener still goes through
     * that call, which `tests/Feature/Marketing` and `PushBodyLanguageTest` drive behaviourally.
     */
    public function test_the_mail_path_this_listener_uses_takes_its_language_from_the_recipient(): void
    {
        $this->assertStringContainsString(
            'asTheRecipientReads',
            (string) file_get_contents(base_path('app/Traits/EmailTemplateTrait.php')),
            'the mail path no longer asks the recipient what language to write in, so a worker would write in the market it booted in',
        );

        $this->assertContains(
            EmailTemplateTrait::class,
            class_uses(CustomerStatusUpdateListener::class),
            'this listener no longer uses the mail path the assertion above is about',
        );
    }

    /** The row the listener reads its template off, which the installation dump carries and a test database does not. */
    private function theEmailTemplateTheListenerReads(): void
    {
        Schema::dropIfExists('email_templates');
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('user_type')->nullable();
            $table->string('template_name')->nullable();
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('button_name')->nullable();
            $table->string('button_url')->nullable();
            $table->string('footer_text')->nullable();
            $table->string('copyright_text')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        // The mail path renders the footer from the social links, so the table has to be there even when it is empty.
        if (!Schema::hasTable('social_medias')) {
            Schema::create('social_medias', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('link')->nullable();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        // EmailTemplate is translatable, so loading one brings its translations along.
        if (!Schema::hasTable('translations')) {
            Schema::create('translations', function (Blueprint $table): void {
                $table->id();
                $table->string('translationable_type');
                $table->unsignedBigInteger('translationable_id');
                $table->string('locale');
                $table->string('key');
                $table->longText('value')->nullable();
            });
        }

        DB::table('email_templates')->insert([
            'user_type' => 'customer',
            'template_name' => 'customer-status-update',
            'title' => 'Your account',
            'body' => 'The status of your account has changed.',
            'status' => 1,
        ]);
    }
}
