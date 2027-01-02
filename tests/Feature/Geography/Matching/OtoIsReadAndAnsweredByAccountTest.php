<?php

namespace Tests\Feature\Geography\Matching;

use App\Enums\Geography\PlaceService;
use App\Models\CarrierPlaceScope;
use App\Models\IntegrationSetting;
use App\Models\OtoAccount;
use App\Models\ProviderCityMapping;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Matching\CarrierScopes;
use App\Services\Geography\Matching\Decider;
use App\Services\Geography\Matching\PlaceDecisions;
use App\Services\Geography\Matching\PlacesCentre;
use Tests\Support\Fulfillment\OtoSimulator;

/** OTO numbers no city and keeps its accounts in a book of its own. OTO itself is played by the simulator. */
class OtoIsReadAndAnsweredByAccountTest extends CarrierPlacesTestCase
{
    private OtoSimulator $oto;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (glob(database_path('migrations/2027_09_04_*.php')) as $file) {
            (require $file)->up();
        }
        OtoSchema::flush();
        config(['fulfillment.enabled' => true]);
        $this->oto = OtoSimulator::start();
    }

    public function test_each_account_is_offered_under_its_own_number_and_environment_and_a_shut_one_is_not(): void
    {
        $test = $this->otoAccount('sim-one');
        $live = $this->otoAccount('sim-two', OtoEnvironment::Live);
        $this->otoAccount('sim-three', isEnabled: false);

        $offered = app(CarrierScopes::class)->offered()->where('carrier', 'oto')->where('country', 'SA')->map(static fn (CarrierScope $one): array => [$one->accountId, $one->environment])->values()->all();

        $this->assertSame([[$test->id, 'test'], [$live->id, 'live']], $offered);
    }

    public function test_the_number_of_an_account_is_never_read_as_an_account_of_another_carrier(): void
    {
        $account = $this->otoAccount('sim-one');
        $this->account();
        IntegrationSetting::query()->whereKey($account->id)->update(['name' => 'Another company']);
        $this->open($account);

        $nameShown = static fn (): string => app(PlacesCentre::class)->scopes()->firstWhere('carrier', 'oto')->account->name;
        $this->assertSame('Simulated account', $nameShown());
        $account->forceFill(['name' => ' '])->save();
        $this->assertSame('#' . $account->id, $nameShown());
    }

    public function test_a_city_without_a_number_is_linked_by_its_name_and_state_and_answered_in_the_words_of_oto(): void
    {
        $scope = $this->open($this->otoAccount('sim-one'));
        $run = $this->read($scope);

        $this->assertSame('full', $run->verdict, (string) $run->reason);
        $this->assertNotNull($this->linkOf($scope, 'riyadh'));
        $answer = app(ResolvesPlacesForCarriers::class)->resolve($scope->asked(), $this->ids['riyadh']);
        $this->assertEquals(['country' => 'Kingdom of Saudi Arabia', 'state' => 'Riyadh Province', 'city' => 'Riyadh'], $answer->fields, 'MySQL keeps the keys of a JSON column in its own order.');
        $this->assertSame(PlaceService::Unknown, $answer->service, 'a city on the list is not yet a city that is served');
    }

    public function test_a_city_whose_state_is_another_one_waits_for_a_person(): void
    {
        $scope = $this->open($this->otoAccount('sim-one', facts: ['cities' => [['country' => 'Kingdom of Saudi Arabia', 'name' => 'Riyadh', 'state' => 'Makkah Province']]]));
        $this->read($scope);

        $this->assertNull($this->linkOf($scope, 'riyadh'));
    }

    public function test_what_is_decided_for_one_account_says_nothing_of_the_other(): void
    {
        $one = $this->open($this->otoAccount('sim-one'));
        $two = $this->open($this->otoAccount('sim-two'));
        $this->read($one);
        $this->read($two);
        $decisions = app(PlaceDecisions::class);
        $decisions->notServed(scope: $one, placeId: $this->ids['riyadh'], mark: $decisions->mark($one, $this->ids['riyadh']), by: new Decider(1), replaces: true);

        $places = app(ResolvesPlacesForCarriers::class);
        $this->assertSame(PlaceService::NotServed, $places->resolve($one->asked(), $this->ids['riyadh'])->service);
        $this->assertSame('Riyadh', $places->resolve($two->asked(), $this->ids['riyadh'])->fields['city']);
        $this->assertSame(0, ProviderCityMapping::query()->where('provider', 'oto')->count(), 'every link stands under its own scope');
    }

    private function open(OtoAccount $account): CarrierPlaceScope
    {
        return $this->scope(accountId: $account->id, carrier: 'oto', environment: $account->environment->value);
    }

    /** @param array<string, mixed> $facts */
    private function otoAccount(string $refreshToken, OtoEnvironment $environment = OtoEnvironment::Test, bool $isEnabled = true, array $facts = []): OtoAccount
    {
        $this->oto->account(refreshToken: $refreshToken, plan: 'EnterprisePackage', base: $environment->baseUrl(), facts: $facts);
        $accounts = app(OtoAccounts::class);

        return $accounts->save(
            id: $accounts->open(name: 'Simulated account', environment: $environment, country: 'SA')->id,
            enabled: $isEnabled,
            settings: ['switches' => array_fill_keys(OtoSwitch::values(), true)],
            secrets: [OtoAccounts::REFRESH_TOKEN => $refreshToken],
        );
    }
}
