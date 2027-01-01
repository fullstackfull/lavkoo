<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Models\AddressCity;
use App\Models\AddressRegion;
use App\Models\Market;
use App\Services\Address\AddressCatalog;
use App\Services\Address\AddressCountry;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\Drafts\MarketDrafts;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Markets\WorldCurrency;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\AddressTestCase;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\LaysMarketDrafts;

/**
 * The draft of Iraq as it really stands in the folder of this shop: one row however often it is laid, never a market that was stopped or retired opened again,
 * nothing else of the shop moved by it, and the country described as `config/home.php` describes it. A shop without the folder prepares no Iraq.
 */
class TheDraftOfIraqTest extends AddressTestCase
{
    use BecomesAShopOfAnotherCountry;
    use LaysMarketDrafts;

    private const IRAQ = 'IQ';

    protected function setUp(): void
    {
        parent::setUp();
        if (!is_file(base_path(MarketDraftFile::FOLDER . '/markets.json'))) {
            $this->markTestSkipped('This shop prepares no market.');
        }
        $this->buildTheRegisterOfMarkets();
        config(['gcc.storefronts.enabled' => true]);
    }

    /** @return array<string, mixed> */
    private function planOfIraq(): array
    {
        return array_column($this->drafts()->plan(), null, 'code')[self::IRAQ];
    }

    private function recordAs(string $state): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => StorefrontLifecycle::settingName(self::IRAQ)], ['value' => json_encode([
            'state' => $state, 'mode' => $state === StorefrontLifecycle::PAUSED ? StorefrontLifecycle::BROWSE_ONLY : null, 'changed_by' => self::PERSON, 'changed_at' => now()->toIso8601String(),
        ])]);
        clearWebConfigCacheKeys();
    }

    public function test_it_says_of_the_country_what_the_configuration_of_a_shop_of_iraq_says(): void
    {
        $draft = app(MarketDraftFile::class)->attributesOf(self::IRAQ);
        $this->nameTheCountry(self::IRAQ);
        $home = require config_path('home.php');

        foreach (['country', 'name', 'path', 'currency', 'timezone', 'phone'] as $said) {
            $this->assertSame($home[$said], $draft[$said], $said);
        }
        $this->assertSame(WorldCurrency::decimalsOf('IQD'), $draft['decimals']);
    }

    public function test_laid_twice_it_is_one_row_and_the_other_markets_and_the_country_of_the_shop_stay_as_they_were(): void
    {
        $shipped = config('gcc.storefronts.countries');
        $home = config('home');

        $this->drafts()->lay(by: self::PERSON);
        $row = Market::query()->where('code', self::IRAQ)->sole()->toArray();
        $trace = DB::table('audit_logs')->count();
        $this->artisan('gcc:markets:draft', ['--apply' => true, '--by' => self::PERSON])->assertSuccessful();

        $this->assertSame($row, Market::query()->where('code', self::IRAQ)->sole()->toArray());
        $this->assertSame($trace, DB::table('audit_logs')->count());
        $this->assertSame($shipped, array_intersect_key(config('gcc.storefronts.countries'), $shipped));
        $this->assertSame([$home, 'SA'], [config('home'), HomeCountry::code()]);
        $this->assertSame([StorefrontLifecycle::DRAFT, false], [app(StorefrontLifecycle::class)->statusOf(self::IRAQ)['state'], config('gcc.storefronts.countries.IQ.active')]);
    }

    /** @return array<string, array{string}> */
    public static function statesAPersonChose(): array
    {
        return ['ready' => [StorefrontLifecycle::READY], 'open' => [StorefrontLifecycle::ACTIVE], 'stopped' => [StorefrontLifecycle::PAUSED]];
    }

    #[DataProvider('statesAPersonChose')]
    public function test_laying_it_again_neither_opens_it_nor_changes_a_word_of_it(string $state): void
    {
        $this->drafts()->lay(by: self::PERSON);
        $this->recordAs($state);
        $before = Market::query()->where('code', self::IRAQ)->sole()->toArray();

        $this->drafts()->lay(by: self::PERSON);

        $this->assertSame([MarketDrafts::STAYS, 'past_being_a_draft'], [$this->planOfIraq()['what'], $this->planOfIraq()['why']]);
        $this->assertSame([$before, $state], [Market::query()->where('code', self::IRAQ)->sole()->toArray(), app(StorefrontLifecycle::class)->statusOf(self::IRAQ)['state']]);
    }

    public function test_a_retired_iraq_stays_retired(): void
    {
        $this->drafts()->lay(by: self::PERSON);
        app(MarketRegisterWriter::class)->retire(code: self::IRAQ, by: self::PERSON, reason: 'Not now');

        $this->drafts()->lay(by: self::PERSON);

        $this->assertSame('retired', $this->planOfIraq()['why']);
        $this->assertTrue(Market::query()->where('code', self::IRAQ)->sole()->isRetired());
    }

    public function test_the_eighteen_governorates_hold_baghdad_and_erbil_and_a_shopper_finds_both_in_either_language(): void
    {
        $this->drafts()->lay(by: self::PERSON);
        $regions = AddressRegion::query()->where('country_code', self::IRAQ)->orderBy('sort_order')->get();
        $this->assertSame([18, 'IQ-BG', 'IQ-AR'], [$regions->count(), $regions[0]->code, $regions[1]->code]);
        $this->assertSame(0, AddressCity::query()->whereIn('region_id', $regions->pluck('id'))->where(static fn ($cities) => $cities->where('name_ar', '')->orWhere('name_en', ''))->count());
        foreach ($regions as $region) {
            $this->assertGreaterThan(0, AddressCity::query()->where('region_id', $region->id)->where('sort_order', '>', 0)->count(), $region->name_en);
        }

        $find = static fn (string $typed): array => app(AddressCatalog::class)->searchCities(query: $typed, country: self::IRAQ)->pluck('name_en')->all();
        foreach (['أربيل' => 'Erbil', 'اربيل' => 'Erbil', 'Erbil' => 'Erbil', 'المنصور' => 'Mansour', 'الكرادة' => 'Karrada (East)', 'الموصل' => 'Mosul', 'Basra' => 'Basra'] as $typed => $place) {
            $this->assertContains($place, $find($typed), $typed);
        }
        $this->assertSame('Erbil', app(AddressCatalog::class)->searchCities(regionId: $regions[1]->id, country: self::IRAQ)->first()->name_en, 'the seat of a governorate is offered first');
    }

    /** The form of an address compares the country in small letters. Written "Iraq", it never showed the governorates of an added market. */
    public function test_the_form_of_an_address_knows_each_added_market_by_the_name_it_writes(): void
    {
        $this->drafts()->lay(by: self::PERSON);

        foreach (['IQ' => ['iq', 'iraq', 'العراق'], 'EG' => ['eg', 'egypt'], 'SY' => ['sy']] as $market => $written) {
            $this->assertSame([], array_diff($written, AddressCountry::spellingsOf([$market])[$market]), $market);
        }
    }

    public function test_a_dinar_is_kept_with_three_decimals_and_twenty_five_thousand_stays_twenty_five_thousand(): void
    {
        $this->drafts()->lay(by: self::PERSON);

        $this->assertSame([3, 3], [app(StorefrontCurrency::class)->decimalsOf('IQD'), config('gcc.storefronts.currency.decimals.IQD')]);
        $this->assertSame(app(StorefrontCurrency::class)->decimalsWrittenIn('KWD'), app(StorefrontCurrency::class)->decimalsWrittenIn('IQD'), 'written as the shop writes its other dinars');
        $this->assertSame('25,000 IQD', amountWithCode(amount: 25000, currencyCode: 'IQD'));
    }
}
