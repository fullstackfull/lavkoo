<?php

namespace Tests\Feature\PaymentEngine\Markets;

use App\Models\Market;
use App\Services\Markets\MarketRegister;
use App\Services\Storefront\MarketsAnOperatorHasOpened;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontPathPrefix;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\LaysMarketDrafts;
use Tests\TestCase;

/**
 * The four switches a new market stands under, each turned alone and all together: which of them lets a draft be described, which lets a visitor reach a market
 * and which only gives it an address. No combination shows a draft to a visitor, and none opens a market of the configuration that nobody opened.
 */
class WhatEachSwitchDoesToADraftTest extends TestCase
{
    use LaysMarketDrafts;

    private const STOREFRONTS = 'gcc.storefronts.enabled';

    private const OPENS = 'gcc.storefronts.lifecycle.opens_a_market';

    private const PATHS = 'gcc.storefronts.paths.enabled';

    private const GULF = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTheRegisterOfMarkets();
        $this->thisShopPrepares([$this->draftOfEgypt(), $this->jordan()]);
        config([self::STOREFRONTS => true]);
        $this->drafts()->lay(by: self::PERSON);
        foreach (self::GULF as $market) {
            config(["gcc.storefronts.countries.{$market}.active" => $market === StorefrontResolver::fromConfig()->defaultCountry()]);
        }
    }

    private function turn(bool $storefronts, bool $register, bool $opens, bool $paths): void
    {
        config([self::STOREFRONTS => $storefronts, MarketRegister::SWITCH => $register, self::OPENS => $opens, self::PATHS => $paths]);
        app(MarketRegister::class)->applyToConfig();
        app(MarketsAnOperatorHasOpened::class)->forget();
    }

    private function recordAs(string $code, string $state): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => StorefrontLifecycle::settingName($code)], ['value' => json_encode([
            'state' => $state, 'mode' => $state === StorefrontLifecycle::PAUSED ? StorefrontLifecycle::BROWSE_ONLY : null, 'changed_by' => self::PERSON, 'changed_at' => now()->toIso8601String(),
        ])]);
        clearWebConfigCacheKeys();
        app(MarketsAnOperatorHasOpened::class)->forget();
    }

    /** @return list<string> */
    private function reached(): array
    {
        return StorefrontResolver::fromConfig()->reachableCountries();
    }

    private function home(): string
    {
        return StorefrontResolver::fromConfig()->defaultCountry();
    }

    /** @return array<string, array{bool, bool, bool, bool}> */
    public static function everyCombination(): array
    {
        $combinations = [];

        foreach (range(0, 15) as $bits) {
            $row = [(bool) ($bits & 8), (bool) ($bits & 4), (bool) ($bits & 2), (bool) ($bits & 1)];
            $combinations[implode(' ', array_map(static fn (bool $on, string $name): string => $name . ($on ? ' on' : ' off'), $row, ['storefronts', 'register', 'opens', 'paths']))] = $row;
        }

        return $combinations;
    }

    #[DataProvider('everyCombination')]
    public function test_a_draft_is_reached_by_no_visitor_under_any_combination(bool $storefronts, bool $register, bool $opens, bool $paths): void
    {
        $this->turn($storefronts, $register, $opens, $paths);
        $resolver = StorefrontResolver::fromConfig();

        $this->assertSame([$this->home()], $this->reached());
        $this->assertFalse($resolver->servesStorefront('EG'));
        $this->assertSame($this->home(), $resolver->resolve(explicitChoice: 'EG', path: '/eg/products', headerChoice: 'EG', rememberedChoice: 'EG'));
        $this->assertSame($register, isset(config('gcc.storefronts.countries')['EG']), 'only the register makes it known to the panel');
        $this->assertSame(2, Market::query()->count(), 'a switch deletes no draft');
    }

    #[DataProvider('everyCombination')]
    public function test_an_opened_market_is_reached_only_with_the_three_and_no_other_market_comes_with_it(bool $storefronts, bool $register, bool $opens, bool $paths): void
    {
        $this->recordAs('EG', StorefrontLifecycle::ACTIVE);
        $this->turn($storefronts, $register, $opens, $paths);

        $isReached = $storefronts && $register && $opens;
        $this->assertEqualsCanonicalizing($isReached ? [$this->home(), 'EG'] : [$this->home()], $this->reached());
        $this->assertSame($isReached && $paths ? 'EG' : null, app(StorefrontPathPrefix::class)->countryOf('eg/products'));
    }

    public function test_a_stopped_market_of_the_configuration_is_shown_as_stopped_and_one_nobody_opened_stays_out(): void
    {
        $this->recordAs('KW', StorefrontLifecycle::PAUSED);
        $this->recordAs('QA', StorefrontLifecycle::READY);

        $this->turn(storefronts: true, register: true, opens: false, paths: true);
        $this->assertSame([$this->home()], $this->reached());

        $this->turn(storefronts: true, register: true, opens: true, paths: true);
        $this->assertEqualsCanonicalizing([$this->home(), 'KW'], $this->reached(), 'a market that was opened and stopped shows its stop; ready, draft and unknown ones do not appear');
        $this->assertSame(StorefrontLifecycle::PAUSED, app(StorefrontLifecycle::class)->statusOf('KW')['state'], 'the switch resumes nothing');
        $this->assertFalse(app(StorefrontLifecycle::class)->isOpenForSale('KW'));
        $this->assertFalse(app(StorefrontLifecycle::class)->isOpenForSale('QA'));
    }

    public function test_a_worker_that_was_running_knows_the_draft_at_its_next_job_and_forgets_it_when_the_register_is_turned_off(): void
    {
        $this->turn(storefronts: true, register: false, opens: true, paths: true);
        $this->assertArrayNotHasKey('EG', config('gcc.storefronts.countries'));

        config([MarketRegister::SWITCH => true]);
        $this->beforeAJob();
        $this->assertArrayHasKey('EG', config('gcc.storefronts.countries'));
        $this->assertSame([$this->home()], $this->reached());

        $this->turn(storefronts: true, register: false, opens: true, paths: true);
        $this->assertArrayNotHasKey('EG', config('gcc.storefronts.countries'));
    }

    private function beforeAJob(): void
    {
        $job = $this->createStub(Job::class);
        Event::dispatch(new JobProcessing('database', $job));
    }
}
