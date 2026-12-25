<?php

namespace Tests\Feature\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentGate;
use Illuminate\Support\Facades\DB;
use Tests\Support\LoadsPassportKeys;

/** The newsletter of the theme, asked for from the customer app: the list, the rule and the record of the form on the website. */
class TheAppAsksForTheNewsletterTest extends MarketingConsentTestCase
{
    use LoadsPassportKeys;

    private const ADDRESS = '/api/v1/newsletter';

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadPassportKeys();
    }

    protected function tearDown(): void
    {
        $this->removePassportKeys();

        parent::tearDown();
    }

    public function test_an_address_is_added_once_and_the_second_time_the_app_is_told_so(): void
    {
        $this->postJson(self::ADDRESS, ['email' => 'app@example.test'])->assertOk()->assertJson(['subscribed' => true]);
        $this->postJson(self::ADDRESS, ['email' => 'app@example.test'])->assertOk()->assertJson(['subscribed' => false]);

        $this->assertSame(1, DB::table('subscriptions')->where('email', 'app@example.test')->count());
    }

    public function test_an_address_added_on_the_website_is_already_there_for_the_app(): void
    {
        $this->post(route('subscription'), ['subscription_email' => 'both@example.test'])->assertRedirect();

        $this->postJson(self::ADDRESS, ['email' => 'both@example.test'])->assertOk()->assertJson(['subscribed' => false]);
    }

    public function test_what_a_guest_types_is_recorded_as_a_claim_as_it_is_on_the_website(): void
    {
        $this->switchConsentOn();

        $this->postJson(self::ADDRESS, ['email' => 'guest@example.test'])->assertOk();

        $consent = CustomerMarketingConsent::query()->sole();
        $this->assertSame(CustomerMarketingConsent::DECISION_PENDING, $consent->decision);
        $this->assertSame([MarketingConsent::PURPOSE_NEWSLETTER, MarketingConsent::SOURCE_NEWSLETTER_FORM, null], [$consent->purpose, $consent->source, $consent->customer_id]);
    }

    public function test_a_customer_who_is_signed_in_gives_their_consent(): void
    {
        $this->switchConsentOn();
        $customer = $this->makeCustomer(email: 'signed-in@example.test');

        $this->actingAs($customer, 'api')->postJson(self::ADDRESS, ['email' => 'signed-in@example.test'])->assertOk();

        $this->assertTrue(app(MarketingConsentGate::class)->allowsCustomer(
            customerId: (int) $customer->id, market: 'SA', channel: MarketingConsent::CHANNEL_EMAIL, purpose: MarketingConsent::PURPOSE_NEWSLETTER,
        ));
    }

    public function test_what_is_not_an_address_is_refused_and_nothing_is_written(): void
    {
        $this->postJson(self::ADDRESS, ['email' => 'not an address'])->assertStatus(422);
        $this->postJson(self::ADDRESS, [])->assertStatus(422);

        $this->assertSame(0, DB::table('subscriptions')->count());
    }

    public function test_it_cannot_be_asked_for_without_end(): void
    {
        for ($asked = 0; $asked < 10; $asked++) {
            $this->postJson(self::ADDRESS, ['email' => "many{$asked}@example.test"])->assertOk();
        }

        $this->postJson(self::ADDRESS, ['email' => 'one-too-many@example.test'])->assertStatus(429);
    }
}
