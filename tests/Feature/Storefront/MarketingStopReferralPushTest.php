<?php

namespace Tests\Feature\Storefront;

use App\Events\CustomerRegisteredViaReferralEvent;
use App\Models\ReferralCustomer;
use App\Models\User;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontMarketingStop;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\FakesThePushService;
use Tests\Support\StopsAStorefront;

/**
 * I1-07.2: the push that tells a referrer their code was used invites a purchase ("once an order is placed you will get your rewards"), so it is not
 * sent to a referrer whose code was used in a storefront that may not sell, and the flag that records that the referrer was told stays at 0 so the
 * state is honest. The registration is fired in the UAE storefront in every state the selling gate closes it (paused in each of the three modes, a
 * draft, ready but not active, active or ready without approved legal texts) and in the controls that sell, and nothing is held back while storefronts
 * are off or while the configuration serves the market.
 *
 * The market asked for is the one the REGISTRATION happened in: `users` carries no `storefront_country`, and both callers of the event are controllers
 * whose request carries the storefront. The website's is bound by its middleware, and is bound here the same way ({@see StorefrontContext::serve()});
 * the app's registration route binds none, so its request is read for the shop it names.
 *
 * Driven through the real event, the real listener and the real push trait, with Firebase and Google's token endpoint faked at the HTTP boundary
 * ({@see FakesThePushService}), so what is asserted is the request that would have left the server.
 */
class MarketingStopReferralPushTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontLegalDocuments;
    use FakesThePushService;
    use StopsAStorefront;

    /** The referrer's device, so that a push that is not held back has somewhere to go. */
    private const DEVICE = 'referrer-device-token';

    private const TYPE = 'referral_code_used';

    /** Numbers the e-mail addresses of one test's customers, which the users table holds one of each. */
    private int $registrations = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCartWorld();
        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');
        $this->giveTheReferralLedgerTheColumnsTheListenerWrites();
        $this->giveCustomersADeviceToken();
        $this->switchStorefrontsOn();
        $this->configureThePushService();
    }

    // ---- the control: a storefront that sells ---------------------------------------------------------------------------------------

    public function test_the_referrer_is_told_when_the_code_is_used_in_a_storefront_that_sells(): void
    {
        $referral = $this->theCodeIsUsedIn(country: 'AE');

        $this->assertCount(1, $this->referralPushesSent(), 'the referrer of a selling storefront is told');
        $this->assertSame(1, (int) $referral->registered_notify, 'and the ledger records that they were');
    }

    public function test_the_referrer_is_told_when_the_code_is_used_in_the_default_storefront(): void
    {
        $referral = $this->theCodeIsUsedIn(country: 'SA');

        $this->assertCount(1, $this->referralPushesSent(), 'Saudi behaviour is unchanged');
        $this->assertSame(1, (int) $referral->registered_notify);
    }

    /** The message itself, in a storefront that sells, is the message the platform sends today: the stop changes whether it is sent, not what it says. */
    public function test_the_push_the_referrer_is_sent_is_unchanged(): void
    {
        $this->theCodeIsUsedIn(country: 'AE');

        $message = $this->referralPushesSent()[0]->data()['message'];

        $this->assertSame(self::DEVICE, $message['token']);
        $this->assertSame(self::TYPE, $message['data']['type']);
        $this->assertNotSame('', (string) $message['notification']['title']);
        $this->assertNotSame('', (string) $message['notification']['body']);
    }

    // ---- the stop ------------------------------------------------------------------------------------------------------------------

    #[DataProvider('statesThatMayNotSell')]
    public function test_the_referrer_is_not_told_when_the_code_is_used_in_a_storefront_that_may_not_sell(Closure $stopTheEmirates): void
    {
        $stopTheEmirates($this);

        $referral = $this->theCodeIsUsedIn(country: 'AE');

        $this->assertSame([], $this->referralPushesSent(), 'a market that cannot take the purchase does not invite one');
        $this->assertSame(0, (int) $referral->registered_notify, 'and the flag does not claim the referrer was told');
    }

    public function test_the_referrer_of_a_storefront_the_configuration_does_not_serve_is_not_told(): void
    {
        config(['gcc.storefronts.countries.AE.active' => false]);

        $referral = $this->theCodeIsUsedIn(country: 'AE');

        $this->assertSame([], $this->referralPushesSent());
        $this->assertSame(0, (int) $referral->registered_notify);
    }

    /** The app registers through a route that binds no storefront, and the shop its header names is the one that is asked. */
    public function test_a_registration_through_the_app_asks_about_the_shop_the_app_was_in(): void
    {
        $this->pause(mode: StorefrontLifecycle::MAINTENANCE);
        $referral = $this->aCodeUsed();
        $referrer = User::findOrFail($referral->ref_by);
        $register = static fn () => event(new CustomerRegisteredViaReferralEvent(referralCustomer: $referral, referredBy: $referrer));

        $this->serveAsHttpRequest(uri: '/api/v1/auth/register', headers: ['X-Storefront' => 'AE']);
        $register();
        $this->assertSame([], $this->referralPushesSent(), 'the Emirati shop is paused');

        $this->serveAsHttpRequest(uri: '/api/v1/auth/register', headers: ['X-Storefront' => 'SA']);
        $register();
        $this->assertCount(1, $this->referralPushesSent(), 'and the Saudi one sells');
    }

    /** The stop is per market: one storefront paused does not silence the referrals of another. */
    public function test_a_referral_of_a_storefront_that_sells_is_told_while_another_storefront_is_paused(): void
    {
        $this->pause(mode: StorefrontLifecycle::MAINTENANCE);

        $referral = $this->theCodeIsUsedIn(country: 'SA');

        $this->assertCount(1, $this->referralPushesSent());
        $this->assertSame(1, (int) $referral->registered_notify);
    }

    /** A referral that was skipped is told the next time its code is used, once the storefront sells again: nothing is latched off. */
    public function test_the_referrer_is_told_again_once_the_storefront_is_resumed(): void
    {
        $this->pause(mode: StorefrontLifecycle::BROWSE_ONLY);
        $this->theCodeIsUsedIn(country: 'AE');
        $this->assertSame([], $this->referralPushesSent());

        $this->lifecycle()->resume(country: 'AE', by: 'The head of the Emirates market', reason: 'The maintenance is over');

        $referral = $this->theCodeIsUsedIn(country: 'AE');

        $this->assertCount(1, $this->referralPushesSent());
        $this->assertSame(1, (int) $referral->registered_notify);
    }

    // ---- while storefronts are off -------------------------------------------------------------------------------------------------

    public function test_nothing_is_held_back_while_storefronts_are_off(): void
    {
        $this->pause(mode: StorefrontLifecycle::MAINTENANCE);
        config(['gcc.storefronts.enabled' => false]);

        $referral = $this->theCodeIsUsedIn(country: 'AE');

        $this->assertCount(1, $this->referralPushesSent(), 'the stop reads nothing while storefronts are off');
        $this->assertSame(1, (int) $referral->registered_notify);
    }

    /** A send that belongs to no market is never skipped, whatever the state of the storefronts. */
    public function test_a_send_that_names_no_market_is_not_held_back(): void
    {
        $this->pause(mode: StorefrontLifecycle::MAINTENANCE);

        $this->assertFalse(app(StorefrontMarketingStop::class)->skips(
            channel: NotificationTypeRegistry::PUSH,
            type: self::TYPE,
            country: null,
        ));
    }

    // ---- the world -----------------------------------------------------------------------------------------------------------------

    /**
     * Fires the registration in the given storefront, through the real event, and returns the ledger row as the listener left it.
     */
    private function theCodeIsUsedIn(string $country): ReferralCustomer
    {
        $referral = $this->aCodeUsed();

        $this->storefrontOf($country)->serve(static fn () => event(new CustomerRegisteredViaReferralEvent(
            referralCustomer: $referral,
            referredBy: User::findOrFail($referral->ref_by),
        )));

        return $referral->refresh();
    }

    /** Somebody whose code a new customer has used, and who has not been told of it. */
    private function aCodeUsed(): ReferralCustomer
    {
        $registration = ++$this->registrations;
        $referrer = $this->makeCustomer(['email' => "referrer-{$registration}@example.test", 'cm_firebase_token' => self::DEVICE]);
        $newCustomer = $this->makeCustomer(['email' => "referred-{$registration}@example.test"]);

        return ReferralCustomer::unguarded(static fn (): ReferralCustomer => ReferralCustomer::create([
            'user_id' => $newCustomer->id,
            'ref_by' => $referrer->id,
            'registered_notify' => 0,
        ]));
    }

    /** The context the middleware would have bound for a request served from this market. */
    private function storefrontOf(string $country): StorefrontContext
    {
        $context = StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: $country);

        $this->assertNotNull($context, "the platform records a storefront for {$country}");

        return $context;
    }

    /** @return list<Request> the pushes of a used referral code that left the server */
    private function referralPushesSent(): array
    {
        return array_values(array_filter(
            $this->pushesSent(),
            static fn (Request $request): bool => ($request->data()['message']['data']['type'] ?? null) === self::TYPE,
        ));
    }

    /** The address world's referral ledger is narrower than production's: the listener writes the flag that says the referrer was told. */
    private function giveTheReferralLedgerTheColumnsTheListenerWrites(): void
    {
        if (!Schema::hasColumn('referral_customers', 'registered_notify')) {
            Schema::table('referral_customers', static function (Blueprint $table): void {
                $table->boolean('registered_notify')->default(false);
            });
        }
    }

    private function giveCustomersADeviceToken(): void
    {
        if (!Schema::hasColumn('users', 'cm_firebase_token')) {
            Schema::table('users', static function (Blueprint $table): void {
                $table->string('cm_firebase_token')->nullable();
            });
        }
    }
}
