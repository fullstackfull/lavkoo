<?php

namespace Tests\Feature\Marketing;

use App\Models\User;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingSubject;
use App\Services\Marketing\MarketingUnsubscribeLink;
use Closure;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * i:184 "Withdrawing consent stops the next send of the same schedule", with nothing between the person and the sender: the answer is given on
 * the page the shop serves, or by the link in the message that was sent, and the next run of the same sender is the real one.
 *
 * A form files an answer and a sender asks for one, and each of them can be right on its own while they speak of two different things. So the box
 * of a channel is filled in here once for every sender of that channel, as a browser fills it in, and the sender is then run.
 */
class WithdrawingConsentStopsTheNextSendTest extends TwoShopsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));
        View::share('web_config', ['firebase_otp_verification' => null]);
        // The page asks whether a phone and an address are verified at sign-in.
        Schema::create('login_setups', static function (Blueprint $table): void {
            $table->id();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    /** @return array<string, array{Closure}> every way a person has of saying no after the first reminder */
    public static function everyDoor(): array
    {
        return [
            'the account page of the website' => [
                static fn (self $test, User $customer, string $shop) => $test->savesTheWebsitesAccountPage(customer: $customer, shop: $shop, ticked: []),
            ],
            'the account page of the app' => [
                static fn (self $test, User $customer, string $shop) => $test->answersOnTheAccountPage(customer: $customer, shop: $shop, ticked: []),
            ],
            'the link in the first reminder' => [static fn (self $test, User $customer) => $test->opensTheLinkInTheReminder(customer: $customer)],
            'the link in the first reminder, and then a new address in Kuwait' => [static function (self $test, User $customer): void {
                $test->opensTheLinkInTheReminder(customer: $customer);
                $test->movesTo(customer: $customer, country: 'KW');
            }],
        ];
    }

    /**
     * The Saudi shop writes to nobody who has not agreed. The Emirati one writes until it is told not to, so there a person may also never have
     * been asked before they say no.
     */
    #[DataProvider('everyDoor')]
    public function test_who_says_no_after_the_first_reminder_is_not_sent_the_second(Closure $saysNo): void
    {
        $this->setMarketPolicy(market: 'AE', policy: MarketingConsent::POLICY_OPT_OUT);
        $sayNo = $this->peopleWithACart();
        $stay = $this->peopleWithACart();

        $this->runTheReminder(stage: 1);
        foreach ([...$sayNo, ...$stay] as [$customer, $shop, $what]) {
            $this->assertCount(1, $this->emailsTo($customer), "the first reminder of the {$shop} shop, to who {$what}");
        }

        foreach ($sayNo as [$customer, $shop]) {
            $saysNo($this, $customer, $shop);
        }
        $this->runTheReminder(stage: 2);

        foreach ($sayNo as [$customer, $shop, $what]) {
            $this->assertCount(1, $this->emailsTo($customer), "the second reminder of the {$shop} shop, to who {$what} and then said no");
        }
        foreach ($stay as [$customer, $shop, $what]) {
            $this->assertCount(2, $this->emailsTo($customer), "the second reminder of the {$shop} shop, to who {$what} and said nothing since");
        }
    }

    /**
     * The link never expires, so one from the days when a message was judged by the country of its reader's address is opened as well. It names
     * that country and not the shop that wrote, and whoever opens it is asking that shop to stop, whichever it was.
     */
    public function test_a_link_that_names_the_country_of_an_address_stops_the_shop_that_wrote(): void
    {
        foreach (['SA', 'AE'] as $shop) {
            $this->setMarketPolicy(market: $shop, policy: MarketingConsent::POLICY_OPT_OUT);
        }
        $people = array_map(fn (string $shop): array => [$this->aCustomerWhoLivesIn('KW'), $shop], ['SA', 'AE']);
        $stays = $this->aCustomerWhoLivesIn('KW');
        foreach ([...$people, [$stays, 'SA']] as [$customer, $shop]) {
            $this->abandonsACart($customer, $shop);
        }

        $this->runTheReminder(stage: 1);
        foreach ($people as [$customer, $shop]) {
            $this->assertCount(1, $this->emailsTo($customer), "the first reminder of the {$shop} shop");
            $this->get($this->aLinkOfBeforeShopsWereTheKey(customer: $customer, market: 'KW'))->assertOk();
            $this->serveNobody();
        }
        $this->runTheReminder(stage: 2);

        foreach ($people as [$customer, $shop]) {
            $this->assertCount(1, $this->emailsTo($customer), "the {$shop} shop wrote again to who opened the link in its message");
        }
        $this->assertCount(2, $this->emailsTo($stays));
    }

    /** The box says "send me offers and news", and every sender of its channel reads the answer: the yes, and the no that takes it back. */
    public function test_the_box_of_a_channel_answers_every_sender_of_that_channel(): void
    {
        foreach (self::SENDERS as $sender => $channel) {
            $ticksIt = $this->aCustomerWhoLivesIn('SA');
            $leavesItEmpty = $this->aCustomerWhoLivesIn('SA');
            $this->savesTheWebsitesAccountPage(customer: $ticksIt, shop: 'SA', ticked: [$channel]);
            $this->savesTheWebsitesAccountPage(customer: $leavesItEmpty, shop: 'SA', ticked: []);

            $this->send($sender, 'SA', $ticksIt, $leavesItEmpty);
            $this->assertSame(1, $this->received(sender: $sender, customer: $ticksIt), "{$sender}, to who ticked the box");
            $this->assertSame(0, $this->received(sender: $sender, customer: $leavesItEmpty), "{$sender}, to who left it empty");

            $this->savesTheWebsitesAccountPage(customer: $ticksIt, shop: 'SA', ticked: []);
            $this->sendTheNext(sender: $sender, shop: 'SA', customer: $ticksIt);
            $this->assertSame(1, $this->received(sender: $sender, customer: $ticksIt), "the next {$sender}, to who took it back");
        }
    }

    /** Where nobody has to agree first, a box that was shown and left empty is a no, and it is written down. */
    public function test_an_empty_box_silences_every_sender_where_nobody_has_to_agree_first(): void
    {
        $this->setMarketPolicy(market: 'SA', policy: MarketingConsent::POLICY_OPT_OUT);

        foreach (array_keys(self::SENDERS) as $sender) {
            $neverAsked = $this->aCustomerWhoLivesIn('SA');
            $leavesItEmpty = $this->aCustomerWhoLivesIn('SA');
            $this->savesTheWebsitesAccountPage(customer: $leavesItEmpty, shop: 'SA', ticked: []);

            $this->send($sender, 'SA', $neverAsked, $leavesItEmpty);

            $this->assertSame(1, $this->received(sender: $sender, customer: $neverAsked), "{$sender}, to who was never asked");
            $this->assertSame(0, $this->received(sender: $sender, customer: $leavesItEmpty), "{$sender}, to who was asked and left the box empty");
        }
    }

    // ---- the people -----------------------------------------------------------------------------------------------------------------

    /** @return list<array{User, string, string}> who may be sent a first reminder, by which shop, and what they said there before */
    private function peopleWithACart(): array
    {
        $people = [];

        foreach ([['SA', 'agreed'], ['AE', 'agreed'], ['AE', 'was never asked']] as [$shop, $what]) {
            $customer = $this->aCustomerWhoLivesIn($shop);
            if ($what === 'agreed') {
                $this->savesTheWebsitesAccountPage(customer: $customer, shop: $shop, ticked: [MarketingConsent::CHANNEL_EMAIL]);
            }
            $this->abandonsACart($customer, $shop);
            $people[] = [$customer, $shop, $what];
        }

        return $people;
    }

    private function opensTheLinkInTheReminder(User $customer): void
    {
        [$reminder] = $this->emailsTo($customer);
        $this->get((string) $this->unsubscribeLinkIn((string) $reminder->getHtmlBody()))->assertOk();
        $this->serveNobody();
    }

    /** The link a reminder carried while the market of a message was the country of the person's newest address. */
    private function aLinkOfBeforeShopsWereTheKey(User $customer, string $market): string
    {
        $token = Crypt::encryptString((string) json_encode([
            'subject_hash' => MarketingSubject::forCustomer(customerId: (int) $customer->id),
            'customer_id' => (int) $customer->id,
            'market' => $market,
            'channel' => MarketingConsent::CHANNEL_EMAIL,
            'purpose' => MarketingConsent::PURPOSE_ABANDONED_CART,
        ]));

        return URL::signedRoute(MarketingUnsubscribeLink::ROUTE, ['token' => rtrim(strtr($token, '+/', '-_'), '=')]);
    }

    /** The next message of a sender this person has already heard from, about what the first one was about. */
    private function sendTheNext(string $sender, string $shop, User $customer): void
    {
        match ($sender) {
            self::REMINDER => $this->runTheReminder(stage: 2),
            self::WHATSAPP => $this->offerTheCartsOf($customer),
            self::NEWSLETTER => $this->sendTheNewsletterOf(shop: $shop),
            self::REFERRAL => $this->somebodyUsesTheCodeOf(referrer: $customer, shop: $shop),
        };
    }

    /** @param list<string> $ticked the channels whose box is ticked; every other box the page shows is left empty */
    private function savesTheWebsitesAccountPage(User $customer, string $shop, array $ticked): void
    {
        $this->actingAs($customer->refresh(), 'customer');
        $this->fillsIn(page: route('user-account'), formId: 'profile_form', shop: $shop, ticked: $ticked)->assertRedirect()->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
    }

    /**
     * Opens a page of this shop, fills in one of its forms and sends it, as a browser does: a field that is disabled is not sent, and a box that
     * is left empty says only what the hidden field before it says.
     *
     * @param list<string> $ticked
     */
    private function fillsIn(string $page, string $formId, string $shop, array $ticked): TestResponse
    {
        $html = new DOMDocument();
        $html->loadHTML((string) $this->get($page, ['X-Storefront' => $shop])->assertOk()->getContent(), LIBXML_NOERROR);
        $inputs = new DOMXPath($html);
        $boxes = array_map(app(MarketingConsentChoice::class)->fieldFor(...), $ticked);
        $form = [];

        foreach ($inputs->query("//form[@id='{$formId}']//input[@name][not(@disabled)][not(@type='file')]") as $input) {
            $name = $input->getAttribute('name');
            if ($input->getAttribute('type') !== 'checkbox' || in_array($name, $boxes, true)) {
                $form[$name] = $input->getAttribute('value');
            }
        }

        $this->assertSame([], array_diff($boxes, array_keys($form)), 'the page shows no such box');
        $action = $inputs->evaluate("string(//form[@id='{$formId}']/@action)");

        try {
            return $this->post($action, $form, ['X-Storefront' => $shop]);
        } finally {
            $this->serveNobody();
        }
    }
}
