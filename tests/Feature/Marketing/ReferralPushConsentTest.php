<?php

namespace Tests\Feature\Marketing;

use App\Events\CustomerRegisteredViaReferralEvent;
use App\Models\ReferralCustomer;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentRecorder;
use App\Services\Marketing\MarketingSubject;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsMarketingConsentSchema;
use Tests\Support\FakesThePushService;

/**
 * I1-05/I1-08 (tracker i:181): the push that tells a referrer their code was used is a MARKETING send to one known person's device, and it
 * asks whether that person agreed to be marketed to -- the same question the e-mail and WhatsApp senders already ask, on the one channel the
 * criterion recorded as "not gated at all".
 *
 * IT IS THE ONLY PUSH TO ONE PERSON THERE IS TO ASK ABOUT. `NotificationTypeRegistry` classifies two push types as marketing: `notification`, the admin's
 * topic broadcast, which has no per-customer recipient to ask the gate about, and `referral_code_used`, which goes to one device belonging to
 * one account. So the criterion's second half stands and its first half does not.
 *
 * THE CONSENT IS THE REFERRER'S, AT THE SHOP THE REGISTRATION CAME THROUGH, because that is the shop the message speaks for: the same one the
 * market stop beside it asks about. The two shops of one platform, both ways round, are in
 * {@see AMarketingMessageNeedsTheConsentOfItsOwnShopTest}. Here no shop is being served, so what answers is the one shop of a platform that has
 * one, and the referrer's own address where the platform has several.
 *
 * A PUSH CARRIES NO LINK, so its way out is the box for notifications on the account page, and nobody is sent one while the store shows no such
 * box.
 *
 * Driven through the real event, the real listener, the real gate and the real push trait, with Firebase and Google's token endpoint faked at
 * the HTTP boundary ({@see FakesThePushService}), so what is asserted is the request that would have left the server.
 */
class ReferralPushConsentTest extends ApiAddressTestCase
{
    use BuildsMarketingConsentSchema;
    use FakesThePushService;

    /** The referrer's device, so that a push that is not held back has somewhere to go. */
    private const DEVICE = 'referrer-device-token';

    private const TYPE = 'referral_code_used';

    /** Numbers the e-mail addresses of one test's customers, which the users table holds one of each. */
    private int $registrations = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->runConsentMigration();
        $this->createOrderPipelineTables();
        $this->giveTheReferralLedgerTheColumnsTheListenerWrites();
        $this->giveCustomersADeviceToken();
        $this->configureThePushService();
    }

    // ---- dormancy: the shipped state, where nothing is asked ------------------------------------------------------------------------

    /** The switch ships off, so the referrer is told exactly as they were before this gate existed. */
    public function test_the_referrer_is_told_while_the_consent_gate_is_off(): void
    {
        $referral = $this->theCodeIsUsedBy($this->aReferrerIn(market: 'Saudi Arabia'));

        $this->assertCount(1, $this->referralPushesSent(), 'with the gate off no consent is read and the push is the push it always was');
        $this->assertSame(1, (int) $referral->registered_notify, 'and the ledger records that the referrer was told');
    }

    /** Deployed before its migration runs: a missing table means "behave exactly as before", never an error in a listener. */
    public function test_the_referrer_is_told_where_the_consent_table_is_not_installed(): void
    {
        $this->switchConsentOn();
        Schema::dropIfExists('customer_marketing_consents');

        $referral = $this->theCodeIsUsedBy($this->aReferrerIn(market: 'Saudi Arabia'));

        $this->assertCount(1, $this->referralPushesSent());
        $this->assertSame(1, (int) $referral->registered_notify);
    }

    /** The message itself is unchanged: the gate decides whether it is sent, not what it says. */
    public function test_the_push_the_referrer_is_sent_is_unchanged(): void
    {
        $this->theCodeIsUsedBy($this->aReferrerIn(market: 'Saudi Arabia'));

        $message = $this->referralPushesSent()[0]->data()['message'];

        $this->assertSame(self::DEVICE, $message['token']);
        $this->assertSame(self::TYPE, $message['data']['type']);
        $this->assertNotSame('', (string) $message['notification']['title']);
        $this->assertNotSame('', (string) $message['notification']['body']);
    }

    // ---- the gate ------------------------------------------------------------------------------------------------------------------

    /** The criterion itself: a marketing send is skipped for a customer with no consent for that market and channel. */
    public function test_a_referrer_who_has_not_agreed_is_not_told(): void
    {
        $this->switchConsentOn();

        $referral = $this->theCodeIsUsedBy($this->aReferrerIn(market: 'Saudi Arabia'));

        $this->assertSame([], $this->referralPushesSent(), 'an opt-in market sends no marketing to somebody who has not agreed');
        $this->assertSame(0, (int) $referral->registered_notify, 'and the flag does not claim the referrer was told');
    }

    public function test_a_referrer_who_agreed_is_told(): void
    {
        $this->switchConsentOn();
        $referrer = $this->aReferrerIn(market: 'Saudi Arabia');
        $this->grantTheReferralPush(customerId: (int) $referrer->id, market: 'SA');

        $referral = $this->theCodeIsUsedBy($referrer);

        $this->assertCount(1, $this->referralPushesSent());
        $this->assertSame(1, (int) $referral->registered_notify);
    }

    public function test_a_referrer_who_withdrew_is_not_told(): void
    {
        $this->switchConsentOn();
        $referrer = $this->aReferrerIn(market: 'Saudi Arabia');
        $this->grantTheReferralPush(customerId: (int) $referrer->id, market: 'SA');
        app(MarketingConsentRecorder::class)->withdraw(
            subjectHash: MarketingSubject::forCustomer(customerId: (int) $referrer->id),
            market: 'SA',
            channel: MarketingConsent::CHANNEL_PUSH,
            purpose: MarketingConsent::PURPOSE_REFERRAL,
            source: MarketingConsent::SOURCE_ACCOUNT_PAGE,
            customerId: (int) $referrer->id,
        );

        $referral = $this->theCodeIsUsedBy($referrer);

        $this->assertSame([], $this->referralPushesSent(), 'the newest decision is the one in force');
        $this->assertSame(0, (int) $referral->registered_notify);
    }

    /** A withdrawal recorded against the address rather than the account stops it too: one person, every name they are known by. */
    public function test_a_withdrawal_recorded_against_the_referrers_address_also_stops_the_push(): void
    {
        $this->switchConsentOn();
        $referrer = $this->aReferrerIn(market: 'Saudi Arabia');
        $this->grantTheReferralPush(customerId: (int) $referrer->id, market: 'SA');
        app(MarketingConsentRecorder::class)->withdraw(
            subjectHash: MarketingSubject::forEmail(email: (string) $referrer->email),
            market: 'SA',
            channel: MarketingConsent::CHANNEL_PUSH,
            purpose: MarketingConsent::PURPOSE_REFERRAL,
            source: MarketingConsent::SOURCE_UNSUBSCRIBE_LINK,
        );

        $referral = $this->theCodeIsUsedBy($referrer);

        $this->assertSame([], $this->referralPushesSent(), 'a recorded no under either name wins');
        $this->assertSame(0, (int) $referral->registered_notify);
    }

    /** An opt-out market tells somebody who has never answered: the market's policy decides, not a blanket silence. */
    public function test_an_opt_out_market_tells_a_referrer_who_has_never_answered(): void
    {
        $this->switchConsentOn();
        $this->setMarketPolicy(market: 'SA', policy: MarketingConsent::POLICY_OPT_OUT);

        $referral = $this->theCodeIsUsedBy($this->aReferrerIn(market: 'Kuwait'));

        $this->assertCount(1, $this->referralPushesSent());
        $this->assertSame(1, (int) $referral->registered_notify);
    }

    /** A push has no line to print a link on, so where the account page shows no box for notifications there is no way to stop it, and it is not sent. */
    public function test_nobody_is_told_while_the_account_page_shows_no_box_to_stop_it_with(): void
    {
        $this->switchConsentOn();
        $referrer = $this->aReferrerIn(market: 'Saudi Arabia');
        $this->grantTheReferralPush(customerId: (int) $referrer->id, market: 'SA');

        Config::set('marketing.consent.channels_on_the_forms', ['email', 'whatsapp']);
        $this->assertSame(0, (int) $this->theCodeIsUsedBy($referrer)->registered_notify);

        Config::set('marketing.consent.channels_on_the_forms', ['email', 'whatsapp', 'push']);
        Config::set('marketing.consent.ask_on_the_forms', false);
        $this->assertSame(0, (int) $this->theCodeIsUsedBy($referrer)->registered_notify);
        $this->assertSame([], $this->referralPushesSent());

        Config::set('marketing.consent.ask_on_the_forms', true);
        $this->assertSame(1, (int) $this->theCodeIsUsedBy($referrer)->registered_notify);
        $this->assertCount(1, $this->referralPushesSent());
    }

    // ---- consent for something else is not consent for this ------------------------------------------------------------------------

    public function test_consent_for_another_market_does_not_let_the_push_through(): void
    {
        config(['gcc.storefronts.enabled' => true]);
        $this->switchConsentOn();
        $referrer = $this->aReferrerIn(market: 'Kuwait');
        $this->grantTheReferralPush(customerId: (int) $referrer->id, market: 'SA');

        $referral = $this->theCodeIsUsedBy($referrer);

        $this->assertSame([], $this->referralPushesSent());
        $this->assertSame(0, (int) $referral->registered_notify);
    }

    public function test_consent_for_another_channel_does_not_let_the_push_through(): void
    {
        $this->switchConsentOn();
        $referrer = $this->aReferrerIn(market: 'Saudi Arabia');
        $this->grantTheReferralPush(customerId: (int) $referrer->id, market: 'SA', channel: MarketingConsent::CHANNEL_EMAIL);

        $referral = $this->theCodeIsUsedBy($referrer);

        $this->assertSame([], $this->referralPushesSent());
        $this->assertSame(0, (int) $referral->registered_notify);
    }

    public function test_consent_for_another_purpose_does_not_let_the_push_through(): void
    {
        $this->switchConsentOn();
        $referrer = $this->aReferrerIn(market: 'Saudi Arabia');
        $this->grantTheReferralPush(customerId: (int) $referrer->id, market: 'SA', purpose: MarketingConsent::PURPOSE_NEWSLETTER);

        $referral = $this->theCodeIsUsedBy($referrer);

        $this->assertSame([], $this->referralPushesSent());
        $this->assertSame(0, (int) $referral->registered_notify);
    }

    // ---- the world -----------------------------------------------------------------------------------------------------------------

    /** A referrer with a device and an address in this country. */
    private function aReferrerIn(string $market): User
    {
        $registration = ++$this->registrations;
        $referrer = $this->makeCustomer(['email' => "referrer-{$registration}@example.test", 'cm_firebase_token' => self::DEVICE]);
        $this->makeLegacyAddress((int) $referrer->id, overrides: ['country' => $market, 'email' => (string) $referrer->email]);

        return $referrer;
    }

    /** Fires the registration through the real event, and returns the ledger row as the listener left it. */
    private function theCodeIsUsedBy(User $referrer): ReferralCustomer
    {
        $registration = ++$this->registrations;
        $newCustomer = $this->makeCustomer(['email' => "referred-{$registration}@example.test"]);
        $referral = ReferralCustomer::unguarded(static fn (): ReferralCustomer => ReferralCustomer::create([
            'user_id' => $newCustomer->id,
            'ref_by' => $referrer->id,
            'registered_notify' => 0,
        ]));

        event(new CustomerRegisteredViaReferralEvent(referralCustomer: $referral, referredBy: $referrer));

        return $referral->refresh();
    }

    private function grantTheReferralPush(
        int $customerId,
        string $market,
        string $channel = MarketingConsent::CHANNEL_PUSH,
        string $purpose = MarketingConsent::PURPOSE_REFERRAL,
    ): void {
        app(MarketingConsentRecorder::class)->grantForCustomer(
            customerId: $customerId,
            market: $market,
            channel: $channel,
            purpose: $purpose,
            source: MarketingConsent::SOURCE_ACCOUNT_PAGE,
        );
    }

    /** The gate, and the boxes of the account page, which are the way out of a push. */
    private function switchConsentOn(): void
    {
        Config::set('marketing.consent.enabled', true);
        Config::set('marketing.consent.ask_on_the_forms', true);
    }

    private function setMarketPolicy(string $market, string $policy): void
    {
        Config::set('marketing.consent.policies.' . $market, $policy);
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
