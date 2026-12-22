<?php

namespace Tests\Feature\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingSubject;
use Illuminate\Support\Facades\Config;
use ReflectionClass;

/**
 * The registration form and the account page ask the customer for their marketing choice, and file it (A2-13).
 *
 * The store could record a decision from the start; what it had no way of receiving was one made anywhere but the newsletter box, so a
 * customer who had ticked nothing could not be told apart from a customer nobody had asked. This covers the two forms:
 *
 *  - **a box answers for its whole channel** -- it says "send me offers and news", so it files one row for each marketing purpose;
 *  - **a box that was shown and left empty is a no, and it is written down** -- in an `opt_out` market a purpose without a row is a purpose
 *    that is sent. A box the form did not show is no answer at all;
 *  - **every channel that has a sender has a box**, unless the store says otherwise;
 *  - **a page save that changes nothing writes nothing**, because the store is append-only and a row per save is noise, not a trail;
 *  - **it is dormant twice over** -- the switch off, or the consent gate off, and the forms ask nothing and nothing is written.
 */
class TheFormsAskForTheMarketingChoiceTest extends MarketingConsentTestCase
{
    private function choice(): MarketingConsentChoice
    {
        return app(MarketingConsentChoice::class);
    }

    private function askOnTheForms(): void
    {
        $this->switchConsentOn();
        Config::set('marketing.consent.ask_on_the_forms', true);
    }

    private function decisionsOf(int $customerId): array
    {
        return CustomerMarketingConsent::query()
            ->where('subject_hash', MarketingSubject::forCustomer(customerId: $customerId))
            ->orderBy('id')
            ->pluck('decision')
            ->all();
    }

    public function test_the_forms_ask_nothing_and_write_nothing_while_the_switch_is_off(): void
    {
        $customer = $this->makeCustomer('quiet@example.test');

        $this->assertFalse($this->choice()->offered(), 'the forms ask by default, so every store gets a new field it did not have');
        $this->assertSame(0, $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']));
        $this->assertSame(0, $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']));
        $this->assertSame([], $this->decisionsOf((int) $customer->id));
    }

    public function test_it_asks_nothing_while_the_consent_gate_itself_is_off(): void
    {
        Config::set('marketing.consent.ask_on_the_forms', true);

        $this->assertFalse(app(MarketingConsentGate::class)->enabled());
        $this->assertFalse($this->choice()->offered(), 'the forms ask although the store has no consent gate to file the answer in');
    }

    public function test_registration_files_a_grant_for_every_purpose_of_a_ticked_channel(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer('granting@example.test');

        $this->assertSame(
            count(MarketingConsent::PURPOSES),
            $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']),
        );
        $this->assertTrue($this->choice()->holdsAGrant(customerId: (int) $customer->id, channel: MarketingConsent::CHANNEL_EMAIL));

        $rows = CustomerMarketingConsent::query()->get();
        $this->assertEqualsCanonicalizing(MarketingConsent::PURPOSES, $rows->pluck('purpose')->all(), 'a sender would ask for a purpose the box did not file');
        $this->assertSame([CustomerMarketingConsent::DECISION_GRANTED], $rows->pluck('decision')->unique()->all());
        $this->assertSame([MarketingConsent::SOURCE_REGISTRATION], $rows->pluck('source')->unique()->all(), 'the row does not say where the decision was made');
        $this->assertSame([MarketingConsent::CHANNEL_EMAIL], $rows->pluck('channel')->unique()->all());
    }

    public function test_registration_files_nothing_for_a_box_it_did_not_show(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer('silent@example.test');

        $this->assertSame(0, $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: []));
        $this->assertSame([], $this->decisionsOf((int) $customer->id), 'a box nobody showed was filed as a refusal, which claims a decision nobody made');
        $this->assertFalse($this->choice()->holdsAGrant(customerId: (int) $customer->id, channel: MarketingConsent::CHANNEL_EMAIL));
    }

    public function test_registration_writes_down_the_refusal_of_a_box_shown_and_left_empty(): void
    {
        $this->askOnTheForms();
        $this->setMarketPolicy(market: 'SA', policy: MarketingConsent::POLICY_OPT_OUT);
        $customer = $this->makeCustomer('refusing@example.test');
        $mayBeSent = fn (string $purpose): bool => app(MarketingConsentGate::class)->allowsCustomer(
            customerId: (int) $customer->id,
            market: 'SA',
            channel: MarketingConsent::CHANNEL_EMAIL,
            purpose: $purpose,
        );
        $this->assertTrue($mayBeSent(MarketingConsent::PURPOSE_ABANDONED_CART), 'an opt-out market sends to somebody who never answered, or this measures nothing');

        $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: ['marketing_consent_email' => '0']);

        foreach (MarketingConsent::PURPOSES as $purpose) {
            $this->assertFalse($mayBeSent($purpose), "a refusal that nobody wrote down lets {$purpose} go out");
        }
    }

    public function test_the_account_page_withdraws_a_grant_the_customer_unticks(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer('changing@example.test');

        $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']);

        $this->assertSame(
            count(MarketingConsent::PURPOSES),
            $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: ['marketing_consent_email' => '0']),
        );
        $this->assertSame(
            $this->oneRowPerPurpose(CustomerMarketingConsent::DECISION_GRANTED, CustomerMarketingConsent::DECISION_WITHDRAWN),
            $this->decisionsOf((int) $customer->id),
            'the grant was edited or replaced instead of a withdrawal being appended',
        );
        $this->assertFalse($this->choice()->holdsAGrant(customerId: (int) $customer->id, channel: MarketingConsent::CHANNEL_EMAIL));

        $this->assertSame(
            MarketingConsent::SOURCE_ACCOUNT_PAGE,
            CustomerMarketingConsent::query()->latest('id')->first()->source,
            'the withdrawal does not say it was made on the account page',
        );
    }

    public function test_the_account_page_can_grant_again_and_a_save_that_changes_nothing_writes_nothing(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer('again@example.test');

        $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']);
        $rowsOfTheSameYes = $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']);
        $this->assertSame(0, $rowsOfTheSameYes, 'a save that changes nothing wrote a row');
        $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: ['marketing_consent_email' => '0']);
        $rowsOfTheSameNo = $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: ['marketing_consent_email' => '0']);
        $this->assertSame(0, $rowsOfTheSameNo, 'a second save of the same refusal wrote a row');

        $this->assertSame(
            $this->oneRowPerPurpose(CustomerMarketingConsent::DECISION_GRANTED, CustomerMarketingConsent::DECISION_WITHDRAWN),
            $this->decisionsOf((int) $customer->id),
        );
    }

    public function test_the_forms_ask_about_every_channel_that_has_a_sender_unless_the_store_says_otherwise(): void
    {
        $this->askOnTheForms();

        $this->assertSame([MarketingConsent::CHANNEL_EMAIL, MarketingConsent::CHANNEL_WHATSAPP, MarketingConsent::CHANNEL_PUSH], $this->choice()->channels());
    }

    /** A newsletter sign-up is a yes to the newsletter, so the box, which says more than that, stays empty until the customer ticks it. */
    public function test_a_newsletter_sign_up_does_not_tick_the_box_of_the_whole_channel(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer('newsletter-only@example.test');

        $this->actingAs($customer, 'customer')->post(route('subscription'), ['subscription_email' => $customer->email])->assertRedirect();

        $this->assertSame([CustomerMarketingConsent::DECISION_GRANTED], $this->decisionsOf((int) $customer->id));
        $this->assertFalse($this->choice()->holdsAGrant(customerId: (int) $customer->id, channel: MarketingConsent::CHANNEL_EMAIL));
    }

    /**
     * The purposes are listed in one place, and a box files the whole list, so a purpose somebody adds is asked about from the day it is added.
     */
    public function test_every_marketing_purpose_is_on_the_list_a_box_answers_for(): void
    {
        $declared = array_filter(
            (new ReflectionClass(MarketingConsent::class))->getConstants(),
            static fn (string $name): bool => str_starts_with($name, 'PURPOSE_'),
            ARRAY_FILTER_USE_KEY,
        );

        $this->assertNotEmpty($declared, 'no purpose was found, so this compares nothing');
        $this->assertEqualsCanonicalizing(array_values($declared), MarketingConsent::PURPOSES);
    }

    public function test_only_channels_the_store_asks_about_are_filed(): void
    {
        $this->askOnTheForms();
        Config::set('marketing.consent.channels_on_the_forms', ['email', 'not_a_channel']);
        $customer = $this->makeCustomer('narrow@example.test');

        $this->assertSame([MarketingConsent::CHANNEL_EMAIL], $this->choice()->channels(), 'a channel this platform has no sender for is asked about');
        $this->assertSame(
            count(MarketingConsent::PURPOSES),
            $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: [
                'marketing_consent_email' => '1',
                'marketing_consent_not_a_channel' => '1',
                'marketing_consent_sms' => '1',
            ]),
            'a channel the store does not ask about was filed from a field somebody posted',
        );
        $this->assertSame([MarketingConsent::CHANNEL_EMAIL], CustomerMarketingConsent::query()->pluck('channel')->unique()->all());
    }

    /** @return list<string> the decisions of answers given one after the other, each filed once per marketing purpose */
    private function oneRowPerPurpose(string ...$answers): array
    {
        return array_merge(...array_map(static fn (string $answer): array => array_fill(0, count(MarketingConsent::PURPOSES), $answer), $answers));
    }
}
