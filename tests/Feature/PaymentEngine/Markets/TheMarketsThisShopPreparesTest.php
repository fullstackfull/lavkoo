<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Models\AddressCity;
use App\Models\AddressRegion;
use App\Models\Market;
use App\Services\Fulfillment\Support\MarketPhone;
use App\Services\Fulfillment\Support\MarketPostalCode;
use App\Services\Identity\CustomerPhone;
use App\Services\Identity\OneTimeCodeNumber;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\Drafts\MarketDrafts;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Carbon;
use Tests\Feature\Address\AddressTestCase;
use Tests\Support\LaysMarketDrafts;

/**
 * The drafts that really stand in the folder of this shop: that the register, the address list and the readers of a phone number, a postal code and a day take
 * them, each by the rules of its own country. The folder is not carried to another shop, and there the same tests say that nothing is offered.
 */
class TheMarketsThisShopPreparesTest extends AddressTestCase
{
    use LaysMarketDrafts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheRegisterOfMarkets();
        config(['gcc.storefronts.enabled' => true]);
    }

    /** Whether the folder is there. Where it is not, the shop is one that prepares no market, and that is what is proven of it. */
    private function areLaid(): bool
    {
        if (!is_file(base_path(MarketDraftFile::FOLDER . '/markets.json'))) {
            $this->assertSame([], $this->drafts()->plan());

            return false;
        }

        $this->drafts()->lay(by: self::PERSON);

        return true;
    }

    private function servedIn(string $market, callable $callback): mixed
    {
        return (new StorefrontContext(country: $market, currency: StorefrontResolver::fromConfig()->currencyOf($market), storefrontsEnabled: true, storefront: $market))->serve($callback(...));
    }

    public function test_each_is_laid_once_with_its_places_and_stays_closed(): void
    {
        if (!$this->areLaid()) {
            return;
        }

        $this->drafts()->lay(by: self::PERSON);
        $this->assertSame([['EG', 'eg', 'EGP', 2, 'Africa/Cairo', 'مصر'], ['IQ', 'iq', 'IQD', 3, 'Asia/Baghdad', 'العراق'], ['SY', 'sy', 'SYP', 2, 'Asia/Damascus', 'سوريا']], Market::query()->orderBy('code')->get()
            ->map(static fn (Market $market): array => [$market->code, $market->path, $market->currency, $market->decimals, $market->timezone, $market->names['sa']])->all());
        $this->assertSame(['EG' => MarketDrafts::STAYS, 'SY' => MarketDrafts::STAYS, 'IQ' => MarketDrafts::STAYS], $this->whatWouldHappen());
        $this->assertSame(['EG' => 27, 'IQ' => 18, 'SY' => 14], AddressRegion::query()->selectRaw('country_code, count(*) as how_many')->groupBy('country_code')->orderBy('country_code')->pluck('how_many', 'country_code')->all());
        $this->assertSame(314 + 272 + 315, AddressCity::query()->count());
        $this->assertSame([false, false, false], array_map(StorefrontResolver::fromConfig()->servesStorefront(...), ['EG', 'SY', 'IQ']));
    }

    public function test_every_spelling_of_a_number_is_one_number_and_a_number_of_another_country_is_none(): void
    {
        if (!$this->areLaid()) {
            return;
        }

        config(['gcc.identity.canonical_phone.checked' => true]);
        $spellings = [
            'EG' => ['+201012345678', ['01012345678', '1012345678', '+20 101 234 5678', '00201012345678', '٠١٠١٢٣٤٥٦٧٨']],
            'IQ' => ['+9647701234567', ['07701234567', '7701234567', '+964 770 123 4567', '009647701234567', '+964 0770 123 4567', '٠٧٧٠١٢٣٤٥٦٧']],
            'SY' => ['+963933123456', ['0933123456', '933123456', '+963 933 123 456', '00963933123456', '٠٩٣٣١٢٣٤٥٦']],
        ];

        foreach ($spellings as $market => [$international, $typed]) {
            foreach ($typed as $spelling) {
                $this->assertSame($international, $this->servedIn($market, static fn (): string => OneTimeCodeNumber::sentTo($spelling)), "a code goes to one number, typed as {$spelling}");
            }
        }

        $this->assertNull($this->servedIn('EG', static fn (): ?string => CustomerPhone::canonical('01312345678')), 'no Egyptian mobile begins with 13');
        $this->assertNull($this->servedIn('IQ', static fn (): ?string => CustomerPhone::canonical('017901234')), 'a telephone of a house in Baghdad is no mobile');
        $this->assertNull($this->servedIn('IQ', static fn (): ?string => CustomerPhone::canonical('007701234567')), 'the leading nought is taken once');
        $this->assertNull($this->servedIn('EG', static fn (): ?string => CustomerPhone::canonical('0933123456')), 'a Syrian number typed in Egypt is no Egyptian one');
        $this->assertSame('+966512345678', $this->servedIn('SY', static fn (): ?string => CustomerPhone::canonical('+966512345678')), 'a Saudi number keeps its own country in Syria');
        $this->assertSame(['00201012345678', '00963933123456', '009647701234567'], [MarketPhone::internationalForm('EG', '01012345678'), MarketPhone::internationalForm('SY', '0933123456'), MarketPhone::internationalForm('IQ', '07701234567')], 'the leading nought is only of the local form');
    }

    public function test_the_postal_code_is_the_one_of_the_country_and_none_where_it_has_none(): void
    {
        if (!$this->areLaid()) {
            return;
        }

        config(['gcc.storefronts.postal_code.enforced' => true]);
        $this->assertSame([true, false, true], [MarketPostalCode::answersItsMarket('IQ', '10001'), MarketPostalCode::answersItsMarket('IQ', '1000'), MarketPostalCode::answersItsMarket('IQ', '')]);
        $this->assertSame([true, false, true, true], [
            MarketPostalCode::answersItsMarket('EG', '1234567'), MarketPostalCode::answersItsMarket('EG', '123'), MarketPostalCode::answersItsMarket('EG', ''), MarketPostalCode::answersItsMarket('SY', 'anything'),
        ]);
    }

    public function test_a_day_ends_by_the_clock_of_the_market_in_summer_and_in_winter(): void
    {
        if (!$this->areLaid()) {
            return;
        }

        foreach (['2026-07-10 21:30:00' => '2026-07-11', '2026-01-10 21:30:00' => '2026-01-10', '2026-01-10 22:30:00' => '2026-01-11'] as $moment => $day) {
            $this->travelTo(Carbon::parse($moment, 'UTC'));
            $this->assertSame($day, $this->servedIn('EG', static fn (): string => DayOfTheMarket::today()), $moment);
        }

        $this->travelTo(Carbon::parse('2026-07-10 21:30:00', 'UTC'));
        $this->assertSame('2026-07-11', $this->servedIn('SY', static fn (): string => DayOfTheMarket::today()));
        // Half past midnight on the platform's clock of these tests, and still the day before in the Gulf.
        $this->travelTo(Carbon::parse('2026-07-11 00:30:00', (string) config('app.timezone')));
        $this->assertNotSame(date('Y-m-d', now()->getTimestamp()), now()->setTimezone('Asia/Riyadh')->format('Y-m-d'));
        foreach (['SA', 'KW', 'AE'] as $shipped) {
            $this->assertSame(date('Y-m-d', now()->getTimestamp()), $this->servedIn($shipped, static fn (): string => DayOfTheMarket::today()), "{$shipped} keeps the day it had");
        }
        $this->assertSame(date('Y-m-d', now()->getTimestamp()), DayOfTheMarket::today(), 'a panel and a queue keep the clock of the platform');
    }
}
