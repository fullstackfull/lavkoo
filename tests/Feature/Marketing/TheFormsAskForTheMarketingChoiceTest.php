<?php

namespace Tests\Feature\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingSubject;
use Illuminate\Support\Facades\Config;

/**
 * The registration form and the account page ask the customer for their marketing choice, and file it (A2-13).
 *
 * The store could record a decision from the start; what it had no way of receiving was one made anywhere but the newsletter box, so a
 * customer who had ticked nothing could not be told apart from a customer nobody had asked. This covers the two forms:
 *
 *  - **registration grants and never refuses** -- a box left unticked is not a decision, and an `opt_in` market needs no row to withhold;
 *  - **the account page does both** -- unticking a box the customer holds a grant for is a withdrawal, because there they are deciding;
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

    public function test_registration_files_a_grant_for_a_ticked_channel(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer('granting@example.test');

        $this->assertSame(1, $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']));
        $this->assertSame([CustomerMarketingConsent::DECISION_GRANTED], $this->decisionsOf((int) $customer->id));
        $this->assertTrue($this->choice()->holdsAGrant(customerId: (int) $customer->id, channel: MarketingConsent::CHANNEL_EMAIL));

        $row = CustomerMarketingConsent::query()->latest('id')->first();
        $this->assertSame(MarketingConsent::SOURCE_REGISTRATION, $row->source, 'the row does not say where the decision was made');
        $this->assertSame(MarketingConsent::CHANNEL_EMAIL, $row->channel);
        $this->assertSame(MarketingConsent::PURPOSE_NEWSLETTER, $row->purpose);
    }

    public function test_registration_files_nothing_for_a_box_left_unticked(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer('silent@example.test');

        $this->assertSame(0, $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: []));
        $this->assertSame([], $this->decisionsOf((int) $customer->id), 'an untouched box was filed as a refusal, which claims a decision nobody made');
        $this->assertFalse($this->choice()->holdsAGrant(customerId: (int) $customer->id, channel: MarketingConsent::CHANNEL_EMAIL));
    }

    public function test_the_account_page_withdraws_a_grant_the_customer_unticks(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer('changing@example.test');

        $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']);

        $this->assertSame(1, $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: []));
        $this->assertSame(
            [CustomerMarketingConsent::DECISION_GRANTED, CustomerMarketingConsent::DECISION_WITHDRAWN],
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
        $this->assertSame(0, $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: ['marketing_consent_email' => '1']), 'a save that changes nothing wrote a row');
        $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: []);
        $this->assertSame(0, $this->choice()->recordOnTheAccountPage(customerId: (int) $customer->id, input: []), 'a second save of the same refusal wrote a row');

        $this->assertSame(
            [CustomerMarketingConsent::DECISION_GRANTED, CustomerMarketingConsent::DECISION_WITHDRAWN],
            $this->decisionsOf((int) $customer->id),
        );
    }

    public function test_only_channels_the_store_asks_about_are_filed(): void
    {
        $this->askOnTheForms();
        Config::set('marketing.consent.channels_on_the_forms', ['email', 'not_a_channel']);
        $customer = $this->makeCustomer('narrow@example.test');

        $this->assertSame([MarketingConsent::CHANNEL_EMAIL], $this->choice()->channels(), 'a channel this platform has no sender for is asked about');
        $this->assertSame(
            1,
            $this->choice()->recordAtRegistration(customerId: (int) $customer->id, input: [
                'marketing_consent_email' => '1',
                'marketing_consent_not_a_channel' => '1',
                'marketing_consent_sms' => '1',
            ]),
            'a channel the store does not ask about was filed from a field somebody posted',
        );
        $this->assertSame([MarketingConsent::CHANNEL_EMAIL], CustomerMarketingConsent::query()->pluck('channel')->all());
    }
}
