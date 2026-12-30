<?php

namespace Tests\Feature\Marketing;

use App\Models\NewsletterDelivery;
use App\Services\CustomerAccountDeletionService;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingSubject;
use App\Services\Notification\NewsletterMarkets;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Support\BuildsLedgerTables;
use Tests\Support\StopsAStorefront;

/**
 * The one sender of newsletters, `newsletter:send`: it reads the list of one shop, asks whether each person agreed to it, and writes to each of
 * them once per issue, and only when it is told to.
 *
 * What an issue says about its shop, and that its link works, is asked beside the other senders
 * ({@see AMarketingMessageNeedsTheConsentOfItsOwnShopTest}, {@see WithdrawingConsentStopsTheNextSendTest}).
 */
class TheNewsletterSenderTest extends TwoShopsTestCase
{
    use BuildsLedgerTables;
    use StopsAStorefront;

    private const ISSUE = '2027-01';

    private string $text;

    protected function setUp(): void
    {
        parent::setUp();

        $this->text = (string) tempnam(sys_get_temp_dir(), 'issue');
        file_put_contents($this->text, "The first paragraph.\n\nThe second paragraph.");
    }

    protected function tearDown(): void
    {
        @unlink($this->text);

        parent::tearDown();
    }

    public function test_as_it_ships_it_sends_nothing_and_every_other_refusal_says_what_is_missing(): void
    {
        $this->assertFalse((require config_path('marketing.php'))['newsletter']['enabled'], 'the sender ships switched on');
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);

        foreach ([
            'GCC_MARKETING_NEWSLETTER' => [['marketing.newsletter.enabled' => false], []],
            'GCC_MARKETING_CONSENT' => [['marketing.consent.enabled' => false], []],
            'There is no shop for XX' => [[], ['--market' => 'XX']],
            'This platform is one shop' => [['gcc.storefronts.enabled' => false], ['--market' => 'AE']],
            'Name the issue' => [[], ['issue' => str_repeat('i', 61)]],
            'with --subject' => [[], ['--subject' => ' ']],
            'in --text' => [[], ['--text' => $this->text . '-that-is-not-there']],
        ] as $why => [$settings, $options]) {
            $asTheyWere = array_combine(array_keys($settings), array_map(config(...), array_keys($settings)));
            config($settings);
            $this->assertRefused(why: $why, options: $options);
            config($asTheyWere);
        }

        $this->pause(mode: StorefrontLifecycle::BROWSE_ONLY, country: 'AE');
        $this->assertRefused(why: 'The AE shop may not sell now', options: ['--market' => 'AE']);

        (require database_path('migrations/2026_12_31_100000_add_storefront_country_to_subscriptions.php'))->down();
        app(NewsletterMarkets::class)->flush();
        $this->assertRefused(why: 'does not say which shop an address signed up at', options: []);

        Schema::drop(NewsletterDelivery::TABLE);
        $this->assertRefused(why: 'nowhere to record who was sent an issue', options: []);
    }

    public function test_it_says_how_many_it_would_write_to_and_writes_to_each_person_once_and_only_when_told(): void
    {
        $agreed = $this->aCustomerWhoLivesIn('SA');
        $this->signsUpForTheNewsletter(email: (string) $agreed->email, shop: 'SA', signedInAs: $agreed);
        // One person by two names: the address typed as a visitor, and the account it belongs to, which spells it its own way.
        $knownByTwoNames = $this->aCustomerWhoLivesIn('SA');
        $this->signsUpForTheNewsletter(email: ucfirst((string) $knownByTwoNames->email), shop: 'SA');
        $this->signsUpForTheNewsletter(email: (string) $knownByTwoNames->email, shop: 'SA', signedInAs: $knownByTwoNames);
        $this->signsUpForTheNewsletter(email: 'visitor@example.test', shop: 'SA');

        [$exitCode, $said] = $this->newsletter(options: ['--send' => false]);
        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('Issue 2027-01 would be sent to 2 of the 3 people on the SA list.', $said);
        $this->assertStringContainsString('0 were sent it already and 1 have not agreed to it.', $said);
        $this->assertStringContainsString('Nothing was sent.', $said);
        $this->assertSame([], $this->emails);

        [, $said] = $this->newsletter(options: []);
        $this->assertStringContainsString('Sent 2 message(s).', $said);
        $this->assertCount(1, $this->emailsTo($agreed));
        $this->assertCount(1, [...$this->emailsTo($knownByTwoNames), ...$this->emailsTo(ucfirst((string) $knownByTwoNames->email))]);
        $this->assertCount(2, $this->emails);

        [, $said] = $this->newsletter(options: []);
        $this->assertStringContainsString('would be sent to 0 of the 3 people on the SA list. 2 were sent it already and 1 have not agreed to it.', $said);
        $this->assertCount(2, $this->emails, 'the same issue reached somebody a second time');

        $this->newsletter(options: ['issue' => '2027-02']);
        $this->assertCount(4, $this->emails, 'the next issue is a new one for everybody');

        $this->theRecordOfWhoWasSentAnIssueIsKept();
    }

    /**
     * The address a visitor types belongs to the shop it was typed at. Whether it may be written to is that market's policy, for nobody showed
     * that the address is theirs.
     */
    public function test_a_visitors_sign_up_is_on_the_list_of_the_shop_it_was_typed_at_and_of_no_other(): void
    {
        $this->signsUpForTheNewsletter(email: 'visitor@example.test', shop: 'AE');

        [, $said] = $this->newsletter(options: ['--market' => 'AE']);
        $this->assertStringContainsString('would be sent to 0 of the 1 people on the AE list. 0 were sent it already and 1 have not agreed', $said);
        [, $said] = $this->newsletter(options: ['--market' => 'SA']);
        $this->assertStringContainsString('would be sent to 0 of the 0 people on the SA list', $said);
        $this->assertSame([], $this->emails);

        $this->setMarketPolicy(market: 'AE', policy: MarketingConsent::POLICY_OPT_OUT);
        $this->setMarketPolicy(market: 'SA', policy: MarketingConsent::POLICY_OPT_OUT);
        $this->newsletter(options: ['--market' => 'SA']);
        $this->assertSame([], $this->emails, 'the Saudi shop wrote to somebody who signed up at the Emirati one');
        $this->newsletter(options: ['--market' => 'AE']);
        $this->assertCount(1, $this->emailsTo('visitor@example.test'));
    }

    public function test_a_mailbox_that_refuses_costs_nobody_else_the_issue_and_who_says_no_while_it_goes_out_is_not_written_to(): void
    {
        [$first, $refuses, $saysNo, $last] = array_map(fn (): object => $this->aCustomerWhoLivesIn('SA'), range(1, 4));
        foreach ([$first, $refuses, $saysNo, $last] as $customer) {
            $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        }
        Event::listen(MessageSending::class, function (MessageSending $sending) use ($refuses, $saysNo): void {
            if ($sending->message->getTo()[0]->getAddress() === $refuses->email) {
                $this->answersOnTheAccountPage(customer: $saysNo, shop: 'SA', ticked: []);

                throw new RuntimeException('The mailbox does not exist');
            }
        });

        [$exitCode, $said] = $this->newsletter(options: []);
        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('would be sent to 4 of the 4 people', $said);
        $this->assertStringContainsString('Sent 2 message(s). 1 failed.', $said);
        $this->assertCount(1, $this->emailsTo($first));
        $this->assertCount(0, $this->emailsTo($saysNo), 'a person who said no during the run was written to');
        $this->assertCount(1, $this->emailsTo($last), 'one mailbox that refuses cost the rest their issue');

        [, $said] = $this->newsletter(options: []);
        $this->assertStringContainsString('would be sent to 0 of the 4 people on the SA list. 2 were sent it already and 1 have not agreed', $said);
        $this->assertStringContainsString('1 were not reached', $said);
    }

    /**
     * The list holds an address and an account may leave it, so whoever asks for the messages to stop is asked about by both. What the link in a
     * message stops is that mailbox, whatever becomes of the account that had it, whichever e-mail of the shop the link was in.
     */
    public function test_a_mailbox_that_said_stop_is_left_alone_after_its_account_has_moved_to_another_address(): void
    {
        $this->setMarketPolicy(market: 'SA', policy: MarketingConsent::POLICY_OPT_OUT);
        [$moves, $closes, $wasReminded, $movesAndSaidNothing] = array_map(fn (): object => $this->aCustomerWhoLivesIn('SA'), range(1, 4));
        foreach ([$moves, $closes, $wasReminded, $movesAndSaidNothing] as $customer) {
            $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        }
        $mailboxes = array_map(
            static fn (object $customer): string => (string) $customer->email,
            [$moves, $closes, $wasReminded, $movesAndSaidNothing],
        );

        $this->newsletter(options: []);
        $this->abandonsACart($wasReminded, 'SA');
        $this->runTheReminder();
        foreach ([$moves, $closes, $wasReminded] as $customer) {
            $emails = $this->emailsTo($customer);
            $this->get((string) $this->unsubscribeLinkIn((string) end($emails)->getHtmlBody()))->assertOk();
        }
        $this->emails = [];

        $this->createWalletAndLoyaltyLedgers();
        app(CustomerAccountDeletionService::class)->closeAccount(customer: $closes->refresh());
        foreach ([$moves, $wasReminded, $movesAndSaidNothing] as $number => $customer) {
            $customer->forceFill(['password' => bcrypt('the-present-one')])->save();
            $this->askTheApi(fn (): TestResponse => $this->asCustomer($customer)->putJson('/api/v1/customer/update-profile', [
                'f_name' => $customer->f_name, 'l_name' => $customer->l_name, 'phone' => $customer->phone, 'email' => "moved-{$number}@example.test",
                'current_password' => 'the-present-one',
            ], ['X-Storefront' => 'SA']))->assertOk();
        }
        $this->newsletter(options: ['issue' => '2027-02']);

        $this->assertSame([[], [], []], array_map($this->emailsTo(...), array_slice($mailboxes, 0, 3)), 'a mailbox that said stop was written to');
        $this->assertCount(1, $this->emailsTo($mailboxes[3]));
    }

    /**
     * A message that failed is not one that was sent. Whether the server had it before the failure cannot be told, so nobody is written to again
     * unasked: the next run says how many failed, and writes to them when it is told to.
     */
    public function test_who_was_not_reached_while_the_mail_server_was_down_can_be_written_to_afterwards(): void
    {
        $readers = array_map(fn (): object => $this->aCustomerWhoLivesIn('SA'), range(1, 3));
        foreach ($readers as $customer) {
            $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        }
        $working = 1;
        Event::listen(MessageSending::class, function () use (&$working): void {
            if ($working-- <= 0) {
                throw new TransportException('Connection could not be established with host');
            }
        });
        $this->emails = [];

        [, $said] = $this->newsletter(options: []);
        $this->assertStringContainsString('Sent 1 message(s). 2 failed.', $said);
        $this->assertStringContainsString('--retry-failed', $said);
        $whoWasSentIt = $this->peopleOnRecordAs('sent_at');
        $this->assertCount(1, $whoWasSentIt);
        $this->assertCount(2, $this->peopleOnRecordAs('failed_at'));

        $working = PHP_INT_MAX;
        $this->emails = [];
        [$exitCode, $said] = $this->newsletter(options: []);
        $this->assertStringContainsString('would be sent to 0 of the 3 people on the SA list. 1 were sent it already and 0 have not agreed to it.', $said);
        $this->assertStringContainsString('2 were not reached', $said);
        $this->assertSame([0, []], [$exitCode, $this->emails], 'somebody was written to again without being asked for');

        [, $said] = $this->newsletter(options: ['--retry-failed' => true, '--send' => false]);
        $this->assertStringContainsString('would be sent to 2 of the 3 people', $said);
        [, $said] = $this->newsletter(options: ['--retry-failed' => true]);
        $this->assertStringContainsString('Sent 2 message(s).', $said);
        $this->newsletter(options: ['--retry-failed' => true]);

        $this->assertCount(2, $this->emails);
        $this->assertCount(3, $this->peopleOnRecordAs('sent_at'));
        $this->assertSame([], $this->peopleOnRecordAs('failed_at'));
    }

    /** What stopped between the record and its outcome is neither sent nor failed, so it is told apart and written to by no run. */
    public function test_a_message_a_run_began_and_did_not_finish_is_reported_and_not_sent_again(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        DB::table(NewsletterDelivery::TABLE)->insert([
            'market' => 'SA',
            'issue' => '2027-01',
            'subject_hash' => MarketingSubject::forEmail(email: (string) $customer->email),
        ]);

        foreach ([[], ['--retry-failed' => true]] as $options) {
            [, $said] = $this->newsletter(options: $options);
            $this->assertStringContainsString('would be sent to 0 of the 1 people on the SA list. 0 were sent it already', $said);
            $this->assertStringContainsString('1 were begun by a run that is still going or that stopped', $said);
            $this->assertStringNotContainsString('were not reached', $said);
        }
        $this->assertSame([], $this->emails);
    }

    /** The second run starts while the first is writing to its first reader, so both counted everybody as not yet written to. */
    public function test_two_runs_of_one_issue_at_once_write_to_each_person_once(): void
    {
        $readers = array_map(fn (): object => $this->aCustomerWhoLivesIn('SA'), range(1, 3));
        foreach ($readers as $customer) {
            $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        }
        $theSecondRunHasStarted = false;
        Event::listen(MessageSending::class, function () use (&$theSecondRunHasStarted): void {
            if (!$theSecondRunHasStarted) {
                $theSecondRunHasStarted = true;
                $this->newsletter(options: []);
            }
        });

        $this->newsletter(options: []);

        $this->assertTrue($theSecondRunHasStarted);
        foreach ($readers as $customer) {
            $this->assertCount(1, $this->emailsTo($customer));
        }
    }

    /** The people whose message failed are taken by one run at a time as well, and by no run that was not told to write to them again. */
    public function test_two_runs_that_meet_the_same_failures_write_to_each_person_once(): void
    {
        $readers = array_map(fn (): object => $this->aCustomerWhoLivesIn('SA'), range(1, 3));
        foreach ($readers as $customer) {
            $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);
        }
        $theServerIsDown = true;
        $whatTheOtherRunIsTold = [];
        $attempts = 0;
        Event::listen(MessageSending::class, function () use (&$theServerIsDown, &$whatTheOtherRunIsTold, &$attempts): void {
            $attempts++;
            if ($whatTheOtherRunIsTold !== null) {
                [$options, $whatTheOtherRunIsTold] = [$whatTheOtherRunIsTold, null];
                $this->newsletter(options: $options);
            }
            if ($theServerIsDown) {
                throw new TransportException('Connection could not be established with host');
            }
        });

        // Both runs counted everybody as not written to yet. What the one could not deliver is not for the other to send.
        $this->newsletter(options: []);
        $this->assertCount(3, $this->peopleOnRecordAs('failed_at'));
        $this->assertSame(3, $attempts, 'a run wrote to somebody whose message had failed in the other');

        [$theServerIsDown, $whatTheOtherRunIsTold, $this->emails] = [false, ['--retry-failed' => true], []];
        $this->newsletter(options: ['--retry-failed' => true]);
        foreach ($readers as $customer) {
            $this->assertCount(1, $this->emailsTo($customer), 'two runs that were both told to write again both did');
        }
    }

    public function test_a_platform_of_one_shop_has_one_list_and_names_no_shop_in_an_issue(): void
    {
        $customer = $this->aCustomerWhoLivesIn('AE');
        $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'AE', signedInAs: $customer);
        config(['gcc.storefronts.enabled' => false]);
        $this->signsUpForTheNewsletter(email: (string) $customer->email, shop: 'SA', signedInAs: $customer);

        $this->assertStringContainsString('would be sent to 1 of the 1 people on the SA list', $this->newsletter(options: ['--market' => null])[1]);

        [$issue] = $this->emailsTo($customer);
        $this->assertSame('News of the month', $issue->getSubject());
        $this->assertStringContainsString(self::BRAND, (string) $issue->getHtmlBody());
        $this->assertStringNotContainsString('storefront=', (string) $issue->getHtmlBody());
        $this->assertNotNull($this->unsubscribeLinkIn((string) $issue->getHtmlBody()));
    }

    /** Without the record the same issue would reach the same people again, so its table is not dropped while it holds anybody. */
    private function theRecordOfWhoWasSentAnIssueIsKept(): void
    {
        $migration = require database_path('migrations/2027_02_21_164500_create_newsletter_deliveries_table.php');
        $migration->up();
        $this->assertSame(4, DB::table(NewsletterDelivery::TABLE)->count(), 'running the migration again changed the record');

        try {
            $migration->down();
            $this->fail('the record of who was sent an issue was dropped');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('still records who was sent an issue', $refusal->getMessage());
        }

        DB::table(NewsletterDelivery::TABLE)->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable(NewsletterDelivery::TABLE));
    }

    /** @return list<string> the people whose delivery carries this moment */
    private function peopleOnRecordAs(string $moment): array
    {
        return DB::table(NewsletterDelivery::TABLE)->whereNotNull($moment)->pluck('subject_hash')->all();
    }

    /** @param array<string, mixed> $options */
    private function assertRefused(string $why, array $options): void
    {
        [$exitCode, $said] = $this->newsletter(options: $options);

        $this->assertSame(1, $exitCode, "not refused: {$why}");
        $this->assertStringContainsString($why, $said);
        $this->assertSame([], $this->emails, "refused and sent all the same: {$why}");
    }

    /**
     * Runs the command as an operator would who was told everything, but for what these options change.
     *
     * @param array<string, mixed> $options
     * @return array{int, string} its exit code and what it said
     */
    private function newsletter(array $options): array
    {
        $this->serveNobody();
        $exitCode = Artisan::call('newsletter:send', $options + [
            'issue' => self::ISSUE, '--market' => 'SA', '--subject' => 'News of the month', '--text' => $this->text, '--send' => true,
        ]);

        return [$exitCode, Artisan::output()];
    }
}
