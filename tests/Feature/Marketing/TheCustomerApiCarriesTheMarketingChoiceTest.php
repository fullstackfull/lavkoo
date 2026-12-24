<?php

namespace Tests\Feature\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingSubject;
use Illuminate\Support\Facades\Config;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsMarketingConsentSchema;

/**
 * A2-13's remaining clause, the one its card named for two rounds: **the APP's half.** "Registration and the account page show and store
 * the choices in the website and the app" -- the website's three clauses were built in round 10 and the fourth was "the app", which is
 * another repository's screen AND an API that could not carry the answer.
 *
 * It could not carry it because nothing asked. `MarketingConsentChoice` is the one place a form's answer is read and filed, and it was
 * wired into `RegisterController::submitRegisterData()` and `UserProfileController::getUserProfileUpdate()` -- the WEBSITE's registration
 * and account page -- and into no API route at all. A customer app could post `marketing_consent_email=1` and the server would read it as
 * it reads any unknown field: not at all.
 *
 * Now the same service is asked by the customer API's own registration paths and by its account page, so there is ONE rule and not a
 * second for the app: a ticked box is a yes to every marketing message of its channel, a box shown and left empty is a no that is written
 * down, a box the build did not show is no answer, and nothing at all is read while the consent gate or the forms switch is off -- which
 * is every installation today.
 *
 * What this suite does NOT claim: the app's SCREENS. Showing the boxes is `fullstackfull/lavkooapp`'s work and the criterion's last
 * clause; this is the half that had to exist first, because a screen that can send a choice no endpoint reads is a screen that does
 * nothing. {@see TheApiRegistrationPathsAskForTheMarketingChoiceTest} is the census that keeps a new creation path from being added
 * without the question.
 */
class TheCustomerApiCarriesTheMarketingChoiceTest extends ApiAddressTestCase
{
    use BuildsMarketingConsentSchema;

    private const CHANNEL = MarketingConsent::CHANNEL_EMAIL;

    protected function setUp(): void
    {
        parent::setUp();

        // ONLY the consent table, from its real migration, on top of the API world this case drives the route through. Not
        // `buildMarketingConsentSchema()`: that one empties the database and builds its own inferred `users` and `business_settings`,
        // which is right for a suite that drives the service directly and is two worlds arguing here.
        $this->runConsentMigration();
        $this->theProfileColumnsThisScreenWrites();
    }

    /**
     * The five `users` columns the profile screen writes that the API world does not infer.
     *
     * `BuildsApiAddressSchema` builds the narrowest `users` the address and checkout tests need -- a name, a phone, an address and a
     * balance -- and this screen also writes an image and the four verification columns. Added here rather than in the shared trait,
     * which more than twenty suites build on.
     */
    private function theProfileColumnsThisScreenWrites(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->string('image')->nullable();
            $table->boolean('is_phone_verified')->default(false);
            $table->boolean('is_email_verified')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('email_verification_token')->nullable();
            // `customer/info` counts the people this customer referred, which is a WHERE on this column: a real engine answers
            // "Unknown column" where SQLite is content, so it is added here rather than discovered in CI.
            $table->integer('referred_by')->nullable();
        });
    }

    private function askOnTheForms(): void
    {
        Config::set('marketing.consent.enabled', true);
        Config::set('marketing.consent.ask_on_the_forms', true);
    }

    /** @return list<string> every decision filed for this customer, oldest first */
    private function decisionsOf(int $customerId): array
    {
        return CustomerMarketingConsent::query()
            ->where('subject_hash', MarketingSubject::forCustomer(customerId: $customerId))
            ->orderBy('id')
            ->pluck('decision')
            ->all();
    }

    /** The field the forms use for a channel, from the service rather than from a literal this test made up. */
    private function fieldFor(string $channel): string
    {
        return app(MarketingConsentChoice::class)->fieldFor($channel);
    }

    /** @return list<string> the decisions of answers given one after the other, each filed once per marketing purpose */
    private function oneRowPerPurpose(string ...$answers): array
    {
        return array_merge(...array_map(static fn (string $answer): array => array_fill(0, count(MarketingConsent::PURPOSES), $answer), $answers));
    }

    /** @param array<string, mixed> $extra */
    private function saveTheAccountPage(User $customer, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->asCustomer($customer)->putJson('/api/v1/customer/update-profile', $extra + [
            'f_name' => 'Noura',
            'l_name' => 'Al Qahtani',
            'phone' => $customer->phone,
            'email' => $customer->email,
        ]);
    }

    public function test_the_account_page_of_the_app_files_a_grant_for_a_ticked_channel(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer();

        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 1])->assertOk();

        $this->assertSame(
            $this->oneRowPerPurpose(CustomerMarketingConsent::DECISION_GRANTED),
            $this->decisionsOf((int) $customer->id),
            'the app\'s account page could not file a choice at all before this: the endpoint read no such field',
        );
    }

    public function test_unticking_a_channel_the_customer_holds_withdraws_it_on_the_account_page(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer();

        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 1])->assertOk();
        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 0])->assertOk();

        $this->assertSame(
            $this->oneRowPerPurpose(CustomerMarketingConsent::DECISION_GRANTED, CustomerMarketingConsent::DECISION_WITHDRAWN),
            $this->decisionsOf((int) $customer->id),
            'on the account page the customer is deciding, so unticking is a withdrawal and not a silence',
        );
    }

    public function test_a_save_that_changes_nothing_writes_nothing(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer();

        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 1])->assertOk();
        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 1])->assertOk();

        $this->assertSame(
            $this->oneRowPerPurpose(CustomerMarketingConsent::DECISION_GRANTED),
            $this->decisionsOf((int) $customer->id),
            'the store is append-only, so a row per save would be noise rather than a trail',
        );
    }

    /** A build that shows no box posts no field, and somebody who was never asked has refused nothing. */
    public function test_a_channel_the_build_did_not_ask_about_is_not_a_decision(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer();

        $this->saveTheAccountPage($customer)->assertOk();

        $this->assertSame([], $this->decisionsOf((int) $customer->id), 'a box nobody was shown is not a decision, on any surface');
    }

    /** What the app posts for a box it showed and the customer left empty is '0', and a no is written down. */
    public function test_a_box_the_build_showed_and_the_customer_left_empty_is_filed_as_a_refusal(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer();

        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => '0'])->assertOk();

        $this->assertSame($this->oneRowPerPurpose(CustomerMarketingConsent::DECISION_WITHDRAWN), $this->decisionsOf((int) $customer->id));
    }

    public function test_the_api_writes_nothing_while_the_forms_switch_is_off(): void
    {
        Config::set('marketing.consent.enabled', true);
        Config::set('marketing.consent.ask_on_the_forms', false);
        $customer = $this->makeCustomer();

        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 1])->assertOk();

        $this->assertSame([], $this->decisionsOf((int) $customer->id), 'the forms ask nothing, so a field posted anyway is read by nobody');
    }

    public function test_the_api_writes_nothing_while_the_consent_gate_itself_is_off(): void
    {
        Config::set('marketing.consent.enabled', false);
        Config::set('marketing.consent.ask_on_the_forms', true);
        $customer = $this->makeCustomer();

        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 1])->assertOk();

        $this->assertSame([], $this->decisionsOf((int) $customer->id), 'which is every installation today');
    }

    // ---- and what the app is TOLD to ask, which is how a screen knows there is a question at all ----------------------

    /**
     * An app cannot show a box it was not told about, and must not invent the field name it posts.
     *
     * So `GET api/v1/config` carries the question itself once the forms ask it: whether to ask, the purpose, the channels in the order
     * to show them, and the FIELD for each -- the server's own field names, from the same service that reads them back, which is what
     * keeps a build from drifting from the endpoint.
     */
    public function test_the_config_answer_tells_an_app_to_ask_and_what_to_call_the_fields(): void
    {
        $this->askOnTheForms();

        $answer = app(MarketingConsentChoice::class)->apiAsk();

        $this->assertTrue($answer['marketing_consent']['ask']);
        $this->assertSame(MarketingConsent::PURPOSE_NEWSLETTER, $answer['marketing_consent']['purpose'], 'the builds in use were made against this one name');
        $this->assertSame(MarketingConsent::PURPOSES, $answer['marketing_consent']['purposes'], 'and the answer in a box is filed for all of these');
        $this->assertSame(
            ['email', 'whatsapp', 'push'],
            $answer['marketing_consent']['channels'],
            'the channels the store asks about, in its own order',
        );
        $this->assertSame(
            ['email' => 'marketing_consent_email', 'whatsapp' => 'marketing_consent_whatsapp', 'push' => 'marketing_consent_push'],
            $answer['marketing_consent']['fields'],
            'the field name is the server\'s, so an app that reads it cannot post one the endpoint does not read',
        );
    }

    /**
     * ABSENT, not false, which is the whole of why today's answer does not move.
     *
     * The recorded shape of this answer (`docs/gcc/customer-v1-shapes/config.json`) is taken on a platform with these switches off, and
     * an added key -- even `false` -- would make that contract red and every app's parser read a question nobody is asking.
     */
    public function test_the_config_answer_of_a_platform_that_asks_nothing_carries_no_such_key(): void
    {
        Config::set('marketing.consent.enabled', true);
        Config::set('marketing.consent.ask_on_the_forms', false);
        $this->assertSame([], app(MarketingConsentChoice::class)->apiAsk(), 'the forms ask nothing, so the answer says nothing');

        Config::set('marketing.consent.enabled', false);
        Config::set('marketing.consent.ask_on_the_forms', true);
        $this->assertSame([], app(MarketingConsentChoice::class)->apiAsk(), 'and the gate itself off is the same silence');
    }

    // ---- and what the customer HOLDS, which is what an account page shows ticked ------------------------------------

    /**
     * The website's account page reads `holdsAGrant()` per channel as it renders the boxes. An app has no such moment, so the answer it
     * already asks for carries the same reading.
     *
     * It is the HELD state and not the last decision, which is the distinction that matters on a screen: a grant followed by a
     * withdrawal reads false, and a box that showed the last DECISION would be ticked for a customer who has opted out.
     */
    public function test_the_profile_answer_says_which_choices_the_customer_holds(): void
    {
        $this->askOnTheForms();
        Config::set('marketing.consent.channels_on_the_forms', [self::CHANNEL]);
        $customer = $this->makeCustomer();

        $this->assertSame(
            [self::CHANNEL => false],
            $this->asCustomer($customer)->getJson('/api/v1/customer/info')->assertOk()->json('marketing_consent'),
            'a customer who has decided nothing holds nothing',
        );

        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 1])->assertOk();

        $this->assertSame(
            [self::CHANNEL => true],
            $this->asCustomer($customer)->getJson('/api/v1/customer/info')->assertOk()->json('marketing_consent'),
            'and a grant shows as held, which is what the box must be ticked from',
        );

        $this->saveTheAccountPage($customer, [$this->fieldFor(self::CHANNEL) => 0])->assertOk();

        $this->assertSame(
            [self::CHANNEL => false],
            $this->asCustomer($customer)->getJson('/api/v1/customer/info')->assertOk()->json('marketing_consent'),
            'a withdrawal reads false: the HELD state, not the last decision',
        );
    }

    public function test_the_profile_answer_of_a_platform_that_asks_nothing_carries_no_such_key(): void
    {
        Config::set('marketing.consent.enabled', true);
        Config::set('marketing.consent.ask_on_the_forms', false);
        $customer = $this->makeCustomer();

        $answer = $this->asCustomer($customer)->getJson('/api/v1/customer/info')->assertOk();

        $this->assertNull($answer->json('marketing_consent'), 'absent, so the recorded shape of this answer does not move');
        $this->assertArrayHasKey('f_name', (array) $answer->json(), 'and everything the app already reads is still there');
    }

    public function test_the_profile_is_still_saved_exactly_as_before(): void
    {
        $this->askOnTheForms();
        $customer = $this->makeCustomer();

        $this->saveTheAccountPage($customer, ['f_name' => 'Hessa', $this->fieldFor(self::CHANNEL) => 1])->assertOk();

        $this->assertSame(
            'Hessa',
            (string) DB::table('users')->where('id', $customer->id)->value('f_name'),
            'the consent is additive: the screen it rides on answers and writes what it always did',
        );
    }
}
