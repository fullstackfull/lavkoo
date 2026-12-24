<?php

namespace Tests\Feature\Marketing;

use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingUnsubscribeLink;
use Illuminate\Support\Facades\DB;

/**
 * A person is known by their account and by their address, and a no under either name stops the messages. This is the way back: who refused by
 * the link of a message sent to their address, and says yes in the account of that address later, is written to again once the address is shown
 * to be theirs. Until then the no of the mailbox stands, for anybody can open an account under somebody else's address, and the box of the page
 * says what is in force.
 */
class AYesInAnAccountAnswersTheNoOfItsAddressTest extends TwoShopsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Where nobody has to agree first a visitor on the newsletter list is written to, and the link they get names their address alone.
        $this->setMarketPolicy(market: 'SA', policy: MarketingConsent::POLICY_OPT_OUT);
    }

    public function test_who_refused_as_a_visitor_and_says_yes_in_a_verified_account_is_written_to_until_they_refuse_again(): void
    {
        [$customer, $link] = $this->aCustomerWhoRefusedAsAVisitor(verified: true);
        $this->assertFalse($this->theBoxIsShownTicked($customer));
        $this->assertSame([0, 0], $this->writtenTo($customer), 'an account that said nothing took back what its address refused');

        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->assertTrue($this->theBoxIsShownTicked($customer));
        $this->assertSame([1, 1], $this->writtenTo($customer), 'the box is ticked and nothing is sent');

        $rows = $this->rows();
        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->assertSame($rows, $this->rows(), 'a save that changed nothing was written down');

        $this->opens($link);
        $this->assertFalse($this->theBoxIsShownTicked($customer));
        $this->assertSame([0, 0], $this->writtenTo($customer), 'the same link, opened after the yes, stopped nothing');
        $rows = $this->rows();
        $this->opens($link);
        $this->assertSame($rows, $this->rows(), 'the same no was written down twice');

        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->assertSame([1, 1], $this->writtenTo($customer), 'a yes said twice in an account has no way past the second no');
    }

    /** The yes is on record from the day it was given, and counts from the day the address is shown to be the account's. */
    public function test_the_no_of_an_address_stands_against_an_account_that_has_not_shown_the_address_is_its_own(): void
    {
        [$customer] = $this->aCustomerWhoRefusedAsAVisitor(verified: false);

        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        $this->assertSame([0, 0], $this->writtenTo($customer), 'an account nobody verified took back the no of a mailbox');
        $this->assertFalse($this->theBoxIsShownTicked($customer), 'the box says yes and nothing is sent');

        User::query()->whereKey($customer->id)->update(['is_email_verified' => 1]);
        $this->assertTrue($this->theBoxIsShownTicked($customer));
        $this->assertSame([1, 1], $this->writtenTo($customer));
    }

    /** A yes to one shop, or to the newsletter alone, takes back no more than it says. */
    public function test_a_yes_takes_back_what_it_is_about_and_no_more(): void
    {
        [$customer, $saudiLink] = $this->aCustomerWhoRefusedAsAVisitor(verified: true);
        $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        $this->assertSame([1, 0], $this->writtenTo($customer), 'a newsletter sign-up is a yes to the newsletter alone');
        $this->assertFalse($this->theBoxIsShownTicked($customer));

        $this->opens($saudiLink);
        $this->assertSame([0, 0], $this->writtenTo($customer));
        $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        $this->assertSame([1, 0], $this->writtenTo($customer), 'the second sign-up was taken for the first, which the address has refused since');

        $this->opens($saudiLink);
        $this->answersOnTheAccountPage(customer: $customer, shop: 'AE', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->assertSame([0, 0], $this->writtenTo($customer), 'a yes to the Emirati shop took back a no to the Saudi one');
    }

    /** The mailbox an account has left keeps its own no, whatever the account said while it was registered there. */
    public function test_an_account_that_moved_away_takes_no_refusal_of_its_old_address_with_it(): void
    {
        [$customer] = $this->aCustomerWhoRefusedAsAVisitor(verified: true);
        $oldAddress = (string) $customer->email;
        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $mayBeSentTo = static fn (string $address): bool => app(MarketingConsentGate::class)->allowsPerson(
            customerId: (int) $customer->id,
            email: $address,
            market: 'SA',
            channel: MarketingConsent::CHANNEL_EMAIL,
            purpose: MarketingConsent::PURPOSE_NEWSLETTER,
        );
        $this->assertTrue($mayBeSentTo($oldAddress));

        User::query()->whereKey($customer->id)->update(['email' => 'moved@example.test']);
        $this->assertFalse($mayBeSentTo($oldAddress));
        $this->assertTrue($mayBeSentTo('moved@example.test'));
    }

    /** The link of a message to an account names its address as well, and the account it was sent to may change its mind, verified or not. */
    public function test_who_refused_by_the_link_of_a_message_to_their_account_may_say_yes_again_in_it(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->assertSame([1, 1], $this->writtenTo($customer));
        $linkOfTheirMessage = (string) $this->unsubscribeLinkIn((string) $this->emailsTo($customer)[0]->getHtmlBody());
        $this->opens($linkOfTheirMessage);
        $this->assertSame([0, 0], $this->writtenTo($customer));

        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->assertTrue($this->theBoxIsShownTicked($customer));
        $this->assertSame([1, 1], $this->writtenTo($customer));

        // The same mailbox by itself, with no account in the message: that no is the address's own, whether or not it had said one through the
        // account, and this account has not shown the address is theirs.
        $this->opens($linkOfTheirMessage);
        $this->opens($this->linkOfAMessageToTheAddress((string) $customer->email));
        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_EMAIL]);
        $this->assertSame([0, 0], $this->writtenTo($customer));
    }

    // ---- the people and what they are sent ---------------------------------------------------------------------------------------------

    /** @return array{User, string} who stopped the newsletter as a visitor and opened an account under that address, and the link they used */
    private function aCustomerWhoRefusedAsAVisitor(bool $verified): array
    {
        $address = 'visitor@example.test';
        $link = $this->linkOfAMessageToTheAddress($address);
        $this->opens($link);

        $customer = $this->aCustomerWhoLivesIn('SA');
        $customer->forceFill(['email' => $address, 'is_email_verified' => $verified])->save();

        return [$customer, $link];
    }

    private function linkOfAMessageToTheAddress(string $address): string
    {
        return MarketingUnsubscribeLink::forEmail(
            email: $address,
            market: 'SA',
            channel: MarketingConsent::CHANNEL_EMAIL,
            purpose: MarketingConsent::PURPOSE_NEWSLETTER,
        );
    }

    private function opens(string $link): void
    {
        $this->get($link)->assertOk();
        $this->serveNobody();
    }

    /** @return array{int, int} how many newsletters and how many cart reminders of the Saudi shop reach this customer now */
    private function writtenTo(User $customer): array
    {
        $this->emails = [];
        if (DB::table('subscriptions')->where('email', $customer->email)->doesntExist()) {
            DB::table('subscriptions')->insert(['email' => $customer->email, 'storefront_country' => 'SA']);
        }
        $this->sendTheNewsletterOf(shop: 'SA');
        $newsletters = count($this->emailsTo($customer));

        DB::table('carts')->delete();
        DB::table('abandoned_cart_reminders')->delete();
        $this->abandonsACart($customer, 'SA');
        $this->runTheReminder();

        return [$newsletters, count($this->emailsTo($customer)) - $newsletters];
    }

    private function theBoxIsShownTicked(User $customer): bool
    {
        return $this->servedBy(shop: 'SA', callback: static fn (): bool => app(MarketingConsentChoice::class)->holdsAGrant(
            customerId: (int) $customer->id,
            channel: MarketingConsent::CHANNEL_EMAIL,
        ));
    }

    private function rows(): int
    {
        return DB::table('customer_marketing_consents')->count();
    }
}
