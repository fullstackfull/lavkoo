<?php

namespace Tests\Feature\Marketing;

use App\Models\CustomerMarketingConsent;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingSubject;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;

/**
 * A marketing decision is filed under the shop it was given on. The rows recorded before that named the market of the person's ADDRESS, and the
 * shop beside it, or no shop while there was one. This asks what each of those old rows lets through now, and that none of them is touched.
 *
 * The rule itself is {@see \App\Services\Marketing\MarketingConsentScope}'s. The rows here are written into the table the way the old writers
 * left them, because no writer leaves them so any more.
 */
class AConsentRecordedBeforeShopsWereTheKeyKeepsItsMeaningTest extends MarketingConsentTestCase
{
    private const SHOPS = ['SA', 'AE', 'KW'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->switchConsentOn();
        config(['gcc.storefronts.enabled' => true, 'marketing.consent.ask_on_the_forms' => true]);
    }

    protected function tearDown(): void
    {
        app()->forgetInstance(StorefrontContext::class);

        parent::tearDown();
    }

    /**
     * An old yes counts for the shop it was given on and for no other. An old no counts for that shop and for the market it was filed under as
     * well. A row that names no shop is from the days of one shop, the Saudi one, so it speaks for that shop and for its market.
     */
    public function test_an_old_yes_reaches_the_shop_it_was_given_on_and_an_old_no_is_never_read_narrower_than_it_was_written(): void
    {
        foreach ([
            // the market of the address, the shop, the answer => who may write where people have to agree, and where they do not
            ['KW', 'SA', 'granted', ['SA'], ['SA', 'AE', 'KW']],
            ['KW', null, 'granted', ['SA', 'KW'], ['SA', 'AE', 'KW']],
            ['SA', null, 'granted', ['SA'], ['SA', 'AE', 'KW']],
            ['AE', 'AE', 'granted', ['AE'], ['SA', 'AE', 'KW']],
            ['KW', 'SA', 'withdrawn', [], ['AE']],
            ['KW', null, 'withdrawn', [], ['AE']],
            ['SA', null, 'withdrawn', [], ['AE', 'KW']],
            ['AE', 'AE', 'withdrawn', [], ['SA', 'KW']],
        ] as $customerId => [$market, $shop, $answer, $whereTheyMustAgree, $whereTheyNeedNot]) {
            $customerId++;
            $this->anOldRow(customerId: $customerId, market: $market, shop: $shop, decision: $answer);
            $row = "an old row of market {$market}, shop " . ($shop ?? 'unnamed') . ", {$answer}";

            $this->assertSame($whereTheyMustAgree, $this->shopsThatMayWriteTo(customerId: $customerId, policy: MarketingConsent::POLICY_OPT_IN), $row);
            $this->assertSame($whereTheyNeedNot, $this->shopsThatMayWriteTo(customerId: $customerId, policy: MarketingConsent::POLICY_OPT_OUT), $row);
        }
    }

    /** The box filed the newsletter alone, and the customer was shown "offers and news": it shows their yes, and the next save makes it whole. */
    public function test_an_old_yes_in_the_box_is_shown_as_one_and_the_next_save_files_what_it_left_out(): void
    {
        $this->anOldRow(customerId: 1, market: 'KW', shop: 'SA', decision: 'granted');
        $this->assertFalse($this->mayBeSent(customerId: 1, purpose: MarketingConsent::PURPOSE_ABANDONED_CART), 'a yes was read as more than was filed');

        $choice = app(MarketingConsentChoice::class);
        $this->assertTrue($this->onTheSaudiShop(fn (): bool => $choice->holdsAGrant(customerId: 1, channel: MarketingConsent::CHANNEL_EMAIL)));
        $this->saves(customerId: 1, ticked: true);

        foreach (MarketingConsent::PURPOSES as $purpose) {
            $this->assertTrue($this->mayBeSent(customerId: 1, purpose: $purpose), "the shop may not send {$purpose} to who ticked the box twice");
            $this->assertFalse($this->mayBeSent(customerId: 1, purpose: $purpose, shop: 'KW'), "a yes to the Saudi shop lets {$purpose} of Kuwait's through");
        }
        $this->assertSame(count(MarketingConsent::PURPOSES), CustomerMarketingConsent::query()->count(), 'what was on record already was filed again');
    }

    /** Whoever left the box empty, or followed the link of a reminder, was answering about the channel, whatever single purpose was filed for it. */
    public function test_an_old_no_to_a_channel_stops_every_kind_of_message_on_it_and_no_other_channel(): void
    {
        config(['marketing.consent.default_policy' => MarketingConsent::POLICY_OPT_OUT]);
        $this->anOldRow(customerId: 1, market: 'SA', shop: 'SA', decision: 'withdrawn', source: MarketingConsent::SOURCE_ACCOUNT_PAGE);
        $this->anOldRow(
            customerId: 2,
            market: 'SA',
            shop: 'SA',
            decision: 'withdrawn',
            source: MarketingConsent::SOURCE_UNSUBSCRIBE_LINK,
            purpose: MarketingConsent::PURPOSE_ABANDONED_CART,
        );

        foreach ([1, 2] as $customerId) {
            foreach (MarketingConsent::PURPOSES as $purpose) {
                $this->assertFalse($this->mayBeSent(customerId: $customerId, purpose: $purpose), "customer {$customerId} is still sent {$purpose}");
                $this->assertTrue($this->mayBeSent(customerId: $customerId, purpose: $purpose, channel: MarketingConsent::CHANNEL_WHATSAPP));
            }
        }
    }

    public function test_the_newest_answer_is_in_force_and_every_old_row_stays_as_it_was_written(): void
    {
        $this->anOldRow(customerId: 1, market: 'KW', shop: 'SA', decision: 'granted');
        $this->anOldRow(customerId: 2, market: 'KW', shop: 'SA', decision: 'withdrawn');
        $asWritten = DB::table('customer_marketing_consents')->orderBy('id')->get()->all();

        $this->saves(customerId: 1, ticked: false);
        $this->saves(customerId: 2, ticked: true);

        $this->assertFalse($this->mayBeSent(customerId: 1));
        $this->assertTrue($this->mayBeSent(customerId: 2));
        $this->assertFalse($this->mayBeSent(customerId: 2, shop: 'KW'), 'a new yes to the Saudi shop took back the old no to the Kuwaiti market');
        $this->assertEquals($asWritten, DB::table('customer_marketing_consents')->orderBy('id')->limit(count($asWritten))->get()->all());
    }

    // ---- the rows and the questions --------------------------------------------------------------------------------------------------

    private function anOldRow(
        int $customerId,
        string $market,
        ?string $shop,
        string $decision,
        string $source = MarketingConsent::SOURCE_REGISTRATION,
        string $purpose = MarketingConsent::PURPOSE_NEWSLETTER,
    ): void {
        DB::table('customer_marketing_consents')->insert([
            'customer_id' => $customerId,
            'subject_hash' => MarketingSubject::forCustomer(customerId: $customerId),
            'market' => $market,
            'storefront' => $shop,
            'channel' => MarketingConsent::CHANNEL_EMAIL,
            'purpose' => $purpose,
            'decision' => $decision,
            'source' => $source,
            'recorded_at' => '2026-12-01 10:00:00',
            'created_at' => '2026-12-01 10:00:00',
        ]);
    }

    /** @return list<string> the shops that may send this customer the newsletter by e-mail, under one policy for all of them */
    private function shopsThatMayWriteTo(int $customerId, string $policy): array
    {
        config(['marketing.consent.default_policy' => $policy]);

        return array_values(array_filter(self::SHOPS, fn (string $shop): bool => $this->mayBeSent(customerId: $customerId, shop: $shop)));
    }

    private function mayBeSent(
        int $customerId,
        string $purpose = MarketingConsent::PURPOSE_NEWSLETTER,
        string $shop = 'SA',
        string $channel = MarketingConsent::CHANNEL_EMAIL,
    ): bool {
        return app(MarketingConsentGate::class)->allowsCustomer(customerId: $customerId, market: $shop, channel: $channel, purpose: $purpose);
    }

    /** Saves the account page of the Saudi shop with the box of the e-mail channel ticked or empty. */
    private function saves(int $customerId, bool $ticked): void
    {
        $choice = app(MarketingConsentChoice::class);
        $input = [$choice->fieldFor(channel: MarketingConsent::CHANNEL_EMAIL) => $ticked ? '1' : '0'];

        $this->onTheSaudiShop(fn () => $choice->recordOnTheAccountPage(customerId: $customerId, input: $input));
    }

    private function onTheSaudiShop(callable $callback): mixed
    {
        return StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: 'SA')->serve(callback: $callback(...));
    }
}
