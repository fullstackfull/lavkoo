<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Models\AddressCity;
use App\Models\AddressRegion;
use App\Models\Market;
use App\Services\Markets\Drafts\MarketDrafts;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\AddressTestCase;
use Tests\Support\LaysMarketDrafts;

/** Laying the drafts of new markets: seen before it is done, the same when it is done twice, and never the opening or the reopening of a market. */
class MarketDraftsAreLaidSafelyTest extends AddressTestCase
{
    use LaysMarketDrafts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheRegisterOfMarkets();
        config(['gcc.storefronts.enabled' => true]);
        $this->thisShopPrepares([$this->draftOfEgypt(), $this->jordan()]);
    }

    private function recordAs(string $code, string $state): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => StorefrontLifecycle::settingName($code)], ['value' => json_encode([
            'state' => $state, 'mode' => $state === StorefrontLifecycle::PAUSED ? StorefrontLifecycle::BROWSE_ONLY : null, 'changed_by' => self::PERSON, 'changed_at' => now()->toIso8601String(),
        ])]);
        clearWebConfigCacheKeys();
    }

    public function test_the_plan_and_the_dry_command_write_nothing(): void
    {
        $this->assertSame(['EG' => MarketDrafts::ADDED, 'JO' => MarketDrafts::ADDED], $this->whatWouldHappen());
        $this->assertSame(['regions' => 2, 'cities' => 1], $this->drafts()->plan()[0]['places']);

        $this->artisan('gcc:markets:draft')->expectsOutputToContain('Dry run: nothing was written')->assertSuccessful();

        $this->assertSame([0, 0, 0], [Market::query()->count(), AddressRegion::query()->count(), DB::table('audit_logs')->count()]);
    }

    public function test_the_drafts_are_added_closed_and_a_second_time_changes_nothing(): void
    {
        $shipped = config('gcc.storefronts.countries');

        $this->artisan('gcc:markets:draft', ['--apply' => true, '--by' => self::PERSON])->expectsOutputToContain('No market was opened')->assertSuccessful();

        $this->assertSame(['EG', 'JO'], Market::query()->orderBy('code')->pluck('code')->all());
        $this->assertSame([2, 1], [AddressRegion::query()->where('country_code', 'EG')->count(), AddressCity::query()->count()]);
        foreach (['EG', 'JO'] as $code) {
            $this->assertSame(StorefrontLifecycle::DRAFT, app(StorefrontLifecycle::class)->statusOf($code)['state']);
            $this->assertFalse(config("gcc.storefronts.countries.{$code}.active"));
            $this->assertFalse(StorefrontResolver::fromConfig()->servesStorefront($code));
        }
        $this->assertSame($shipped, array_diff_key(config('gcc.storefronts.countries'), ['EG' => 1, 'JO' => 1]), 'the markets of the configuration are as they were');

        $before = [Market::query()->orderBy('id')->get()->toArray(), DB::table('audit_logs')->count(), AddressRegion::query()->get()->toArray()];
        $this->artisan('gcc:markets:draft', ['--apply' => true, '--by' => self::PERSON])->assertSuccessful();
        $this->assertSame(['EG' => MarketDrafts::STAYS, 'JO' => MarketDrafts::STAYS], $this->whatWouldHappen());
        $this->assertSame($before, [Market::query()->orderBy('id')->get()->toArray(), DB::table('audit_logs')->count(), AddressRegion::query()->get()->toArray()]);
    }

    public function test_only_what_is_empty_is_filled_and_what_a_person_wrote_is_shown_and_stays(): void
    {
        $this->addMarket([...$this->egypt(), 'name' => 'Misr', 'names' => null, 'postal_code_pattern' => null, 'address_places' => null]);

        $egypt = $this->drafts()->plan()[0];
        $this->assertSame(MarketDrafts::COMPLETED, $egypt['what']);
        $this->assertSame(['names', 'postal_code_pattern', 'address_places'], array_keys($egypt['given']));
        $this->assertSame(['name' => ['here' => 'Misr', 'draft' => 'Egypt']], $egypt['differences']);

        $this->drafts()->lay(by: self::PERSON);

        $row = Market::query()->where('code', 'EG')->sole();
        $this->assertSame(['Misr', 'مصر', '/^\d{5}$/', 'from_the_list'], [$row->name, $row->names['sa'], $row->postal_code_pattern, $row->address_places]);
    }

    /** @return array<string, array{string}> */
    public static function statesPastADraft(): array
    {
        return ['ready' => [StorefrontLifecycle::READY], 'active' => [StorefrontLifecycle::ACTIVE], 'stopped' => [StorefrontLifecycle::PAUSED]];
    }

    #[DataProvider('statesPastADraft')]
    public function test_a_market_past_being_a_draft_is_left_as_it_is(string $state): void
    {
        $this->addMarket([...$this->egypt(), 'names' => null]);
        $this->recordAs('EG', $state);
        $before = Market::query()->where('code', 'EG')->sole()->toArray();

        $this->drafts()->lay(by: self::PERSON);

        $this->assertSame([MarketDrafts::STAYS, 'past_being_a_draft'], [$this->drafts()->plan()[0]['what'], $this->drafts()->plan()[0]['why']]);
        $this->assertSame($before, Market::query()->where('code', 'EG')->sole()->toArray());
        $this->assertSame($state, app(StorefrontLifecycle::class)->statusOf('EG')['state']);
        $this->assertSame(0, AddressRegion::query()->count());
    }

    public function test_a_retired_market_is_not_taken_back(): void
    {
        $this->addMarket($this->egypt());
        app(MarketRegisterWriter::class)->retire(code: 'EG', by: self::PERSON, reason: 'Not now');

        $this->drafts()->lay(by: self::PERSON);

        $this->assertTrue(MarketRegister::isRetired('EG'));
        $this->assertSame('retired', $this->drafts()->plan()[0]['why']);
        $this->assertSame(1, Market::query()->where('code', 'EG')->count());
    }

    public function test_a_market_of_the_configuration_and_a_path_that_is_taken_are_never_touched(): void
    {
        $this->thisShopPrepares([[...$this->egypt(), 'code' => 'KW', 'country' => 'KW', 'path' => 'kw'], [...$this->jordan(), 'path' => 'eg']]);
        $this->addMarket($this->egypt());

        $this->assertSame(['KW' => 'described_by_the_configuration', 'JO' => 'its_path_is_taken'], array_column($this->drafts()->plan(), 'why', 'code'));
        $this->drafts()->lay(by: self::PERSON);
        $this->assertSame(['EG'], Market::query()->pluck('code')->all());
    }

    public function test_a_tool_a_nameless_person_a_register_that_is_off_and_a_second_run_at_once_lay_nothing(): void
    {
        $this->artisan('gcc:markets:draft', ['--apply' => true])->assertFailed();

        $held = Cache::lock('markets.drafts.are_laid', 60);
        $held->get();
        $this->assertRefused();
        $held->release();

        config([MarketRegister::SWITCH => false]);
        $this->assertRefused();
        config([MarketRegister::SWITCH => true]);
        $this->assertSame([0, 0], [Market::query()->count(), AddressRegion::query()->count()]);
    }

    public function test_a_shop_that_prepares_nothing_has_nothing_to_lay(): void
    {
        $this->thisShopPreparesNothing();

        $this->artisan('gcc:markets:draft', ['--apply' => true, '--by' => self::PERSON])->expectsOutputToContain('there is nothing to lay')->assertSuccessful();
        $this->assertSame([], $this->drafts()->lay(by: self::PERSON));

        foreach (['markets', 'address_regions', 'address_cities', 'audit_logs'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        $this->assertArrayNotHasKey('EG', config('gcc.storefronts.countries'));
    }

    private function assertRefused(): void
    {
        try {
            $this->drafts()->lay(by: self::PERSON);
            $this->fail('the drafts were laid');
        } catch (InvalidArgumentException $refusal) {
            $this->assertNotSame('', $refusal->getMessage());
        }
    }
}
