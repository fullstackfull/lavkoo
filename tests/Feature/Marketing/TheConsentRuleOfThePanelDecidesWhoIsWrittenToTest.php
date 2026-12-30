<?php

namespace Tests\Feature\Marketing;

use App\Mail\AbandonedCartReminderMail;
use App\Mail\NewsletterMail;
use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingConsentRecorder;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Marketing\Newsletter;
use App\Services\Privacy\ConsentRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\Support\BecomesAShopOfAnotherCountry;

/** Who gets an offer by letter follows the consent rule the owner chose in the panel, and a letter can be stopped with one press and without signing in. */
class TheConsentRuleOfThePanelDecidesWhoIsWrittenToTest extends MarketingConsentTestCase
{
    use BecomesAShopOfAnotherCountry;

    public function test_a_shop_that_asks_first_writes_only_to_who_agreed(): void
    {
        $this->theRuleIs(ConsentRules::ASK_FIRST);
        $this->switchAbandonedCartRemindersOn();
        [$agreed, $silent] = [$this->someoneWithACart('agreed@example.test'), $this->someoneWithACart('silent@example.test')];
        app(MarketingConsentRecorder::class)->grantTheChannel(customerId: (int) $agreed->id, market: 'SA', channel: MarketingConsent::CHANNEL_EMAIL, source: MarketingConsent::SOURCE_ACCOUNT_PAGE);

        $this->assertSame([$agreed->email], $this->whoIsReminded());
        $this->assertNotContains($silent->email, $this->whoIsReminded());
    }

    public function test_a_shop_that_only_tells_writes_until_the_no(): void
    {
        $this->theRuleIs(ConsentRules::TELL);
        $this->switchAbandonedCartRemindersOn();
        $this->someoneWithACart('silent@example.test');

        Mail::fake();
        $this->artisan('cart:remind-abandoned', ['--stage' => 1])->assertSuccessful();
        $letter = Mail::sent(AbandonedCartReminderMail::class)->sole();
        $this->assertNotNull($letter->unsubscribeUrl, 'Every such letter says how it is stopped.');

        // The button of the mail program: a post from nowhere, by nobody signed in and with no page of the shop behind it.
        $this->withMiddleware()->post($letter->unsubscribeUrl, ['List-Unsubscribe' => 'One-Click'])->assertOk();

        $this->assertSame([], $this->whoIsReminded(stage: 2));
        $this->assertFalse(app(MarketingConsentGate::class)->allowsEmail('silent@example.test', 'SA', MarketingConsent::CHANNEL_EMAIL, MarketingConsent::PURPOSE_NEWSLETTER));
    }

    public function test_who_typed_their_address_into_the_form_of_the_newsletter_is_sent_the_newsletter_and_nothing_else_until_the_no(): void
    {
        $this->theRuleIs(ConsentRules::ASK_FIRST);
        $this->switchAbandonedCartRemindersOn();
        $this->post(route('subscription'), ['subscription_email' => 'reader@example.test'])->assertRedirect();
        DB::table('subscriptions')->insert(['email' => 'long-on-the-list@example.test', 'created_at' => now()->subYear()]);

        foreach (['reader@example.test', 'long-on-the-list@example.test'] as $address) {
            $this->assertTrue($this->isSentTheNewsletter($address), $address);
            $this->assertFalse(app(MarketingConsentGate::class)->allowsEmail($address, 'SA', MarketingConsent::CHANNEL_EMAIL, MarketingConsent::PURPOSE_ABANDONED_CART));
        }

        $this->post(MarketingUnsubscribeLink::forEmail(email: 'reader@example.test', market: 'SA', channel: MarketingConsent::CHANNEL_EMAIL, purpose: MarketingConsent::PURPOSE_NEWSLETTER))->assertOk();
        $this->assertFalse($this->isSentTheNewsletter('reader@example.test'));
    }

    public function test_where_the_law_fixes_the_rule_an_address_on_the_list_is_no_yes(): void
    {
        $this->becomeAShopOf('FR');
        $this->theRuleIs(ConsentRules::TELL);
        DB::table('subscriptions')->insert(['email' => 'reader@example.test']);

        $this->assertFalse($this->isSentTheNewsletter('reader@example.test', market: 'FR'));
    }

    private function isSentTheNewsletter(string $address, string $market = 'SA'): bool
    {
        return app(Newsletter::class)->mayBeSentTo(reader: ['email' => $address, 'customer_id' => null], market: $market);
    }

    public function test_an_address_that_was_changed_stops_nobody(): void
    {
        $this->theRuleIs(ConsentRules::TELL);

        $this->post(route('marketing.unsubscribe', ['token' => 'somebody-elses']))->assertForbidden();
    }

    public function test_a_marketing_letter_names_its_way_out_to_the_mail_program(): void
    {
        $letters = [new NewsletterMail(title: 'News', text: 'Text', unsubscribeUrl: 'https://shop.example/stop')];

        foreach ($letters as $letter) {
            $said = $this->headersOf($letter);
            $this->assertSame('<https://shop.example/stop>', $said['List-Unsubscribe']);
            $this->assertSame('List-Unsubscribe=One-Click', $said['List-Unsubscribe-Post']);
        }
    }

    public function test_the_forms_and_the_app_ask_once_the_rule_is_in_force_and_not_where_nobody_is_asked(): void
    {
        $this->assertFalse(app(MarketingConsentChoice::class)->offered());

        foreach ([[ConsentRules::ASK_FIRST, true], [ConsentRules::TELL, true], [ConsentRules::DO_NOT_ASK, false]] as [$rule, $isAsked]) {
            $this->theRuleIs($rule);
            $this->assertSame($isAsked, app(MarketingConsentChoice::class)->offered(), $rule);
            $this->assertSame($isAsked, app(MarketingConsentChoice::class)->apiAsk() !== [], $rule);
        }
    }

    public function test_a_shop_of_the_european_union_asks_first_without_any_setting(): void
    {
        $this->becomeAShopOf('FR');

        $this->assertTrue(app(MarketingConsentGate::class)->enabled());
        $this->assertSame(MarketingConsent::POLICY_OPT_IN, app(MarketingConsentGate::class)->policyFor('FR'));
        $this->assertFalse(app(MarketingConsentGate::class)->allowsEmail('silent@example.test', 'FR', MarketingConsent::CHANNEL_EMAIL, MarketingConsent::PURPOSE_NEWSLETTER));
    }

    private function theRuleIs(string $answer): void
    {
        DB::table('business_settings')->where('type', ConsentRules::RULE)->delete();
        $this->writeBusinessSettings([ConsentRules::RULE => json_encode(['SA' => $answer])]);
        Cache::flush();
    }

    private function someoneWithACart(string $email): User
    {
        $customer = $this->makeCustomer(email: $email);
        $this->makeAbandonedCart(customerId: (int) $customer->id, groupId: 'cart-of-' . $email);

        return $customer;
    }

    /** @return list<string> */
    private function whoIsReminded(int $stage = 1): array
    {
        return app(\App\Services\Retention\AbandonedCartService::class)->findAbandoned(stage: $stage)->pluck('email')->values()->all();
    }

    /** @return array<string, string> what the message itself carries once the mailer has built it */
    private function headersOf(NewsletterMail $letter): array
    {
        config(['mail.default' => 'array']);
        Mail::to('reader@example.test')->send($letter);
        /** @var Email $sent */
        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

        return array_map(static fn (string $name): string => $sent->getHeaders()->get($name)->getBodyAsString(), ['List-Unsubscribe' => 'List-Unsubscribe', 'List-Unsubscribe-Post' => 'List-Unsubscribe-Post']);
    }
}
