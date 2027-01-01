<?php

namespace Tests\Feature\Fulfillment\Direct;

use App\Models\DirectAccount;
use App\Models\DirectParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Providers\Bosta\BostaAccounts;
use App\Services\Fulfillment\Providers\Bosta\BostaClient;
use App\Services\Fulfillment\Providers\Bosta\BostaDocuments;
use App\Services\Fulfillment\Providers\Bosta\BostaOperation;
use App\Services\Fulfillment\Providers\Direct\DirectCompanies;
use App\Services\Fulfillment\Providers\Direct\DirectService;
use App\Services\Fulfillment\Providers\Direct\DirectSwitch;
use App\Services\Fulfillment\Providers\Direct\DocumentedAbility;
use App\Services\Fulfillment\Providers\Flextock\FlextockAccounts;
use App\Services\Fulfillment\Providers\Flextock\FlextockClient;
use App\Services\Fulfillment\Providers\Flextock\FlextockDocuments;
use App\Services\Fulfillment\Providers\Flextock\FlextockOperation;
use App\Services\Fulfillment\Support\ExternalOperations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ClosedMeansNoCallTest extends DirectTestCase
{
    public function test_a_shop_without_an_account_asks_nobody_and_keeps_nothing(): void
    {
        DB::enableQueryLog();
        $this->artisan('fulfillment:poll')->assertSuccessful();
        $asked = collect(DB::getQueryLog())->pluck('query')->filter(static fn (string $query): bool => str_contains($query, 'direct_'));

        $this->assertSame([], $asked->values()->all());
        Http::assertNothingSent();
        $this->assertSame([], array_intersect(DirectCompanies::codes(), array_map(static fn ($identity): string => $identity->code(), app(ProviderRegistry::class)->identities())), 'neither is a source a product can be given');
    }

    public function test_opening_and_saving_an_account_asks_the_company_nothing_and_opens_nothing(): void
    {
        $account = app(BostaAccounts::class)->open(name: 'New', service: DirectService::Shipping, country: 'EG', currency: 'EGP');
        app(BostaAccounts::class)->save($account->id, enabled: true, secrets: [BostaAccounts::API_KEY => 'typed-key']);

        $config = $this->configOf($account);
        foreach (DirectSwitch::cases() as $switch) {
            $this->assertFalse(app(BostaAccounts::class)->isOpen($config, $switch), $switch->value);
        }
        $this->assertTrue($config->bool('dry_run'));
        $this->assertFalse($config->bool('auto_dispatch'));
        $this->assertStringNotContainsString('typed-key', (string) DB::table('direct_accounts')->value('credentials'));
        $this->assertArrayNotHasKey('credentials', DirectAccount::first()->toArray());
        Http::assertNothingSent();
    }

    public function test_every_question_with_a_switch_stays_here_while_the_switch_is_shut(): void
    {
        $accounts = [
            BostaClient::class => [$this->bostaShipping(open: []), BostaOperation::cases()],
            FlextockClient::class => [$this->flextock(open: []), FlextockOperation::cases()],
        ];
        foreach ($accounts as $client => [$account, $operations]) {
            foreach ($operations as $operation) {
                if ($operation->switch() === null) {
                    continue;
                }
                try {
                    app($client)->ask($this->configOf($account)->account(), $operation);
                    $this->fail($operation->value . ' left the host');
                } catch (ProviderUnavailableException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        Http::assertNothingSent();
    }

    public function test_nothing_is_written_at_a_company_while_writing_outward_is_off(): void
    {
        config(['fulfillment.external_writes_enabled' => false]);
        $clients = [
            [app(BostaClient::class), $this->bostaShipping(), BostaOperation::cases(), $this->bosta],
            [app(FlextockClient::class), $this->flextock(), FlextockOperation::cases(), $this->flextock],
        ];
        foreach ($clients as [$client, $account, $operations, $simulator]) {
            foreach ($operations as $operation) {
                if (in_array($operation->value, ExternalOperations::operationsOfKind(ExternalOperations::WRITE), true)) {
                    try {
                        $client->ask($this->configOf($account)->account(), $operation, about: ['number' => '1']);
                        $this->fail($operation->value . ' left the host');
                    } catch (ProviderUnavailableException) {
                        $this->addToAssertionCount(1);
                    }
                }
            }
            $this->assertSame([], array_diff(array_column($simulator->calls, 'operation'), ['signIn']));
        }
    }

    public function test_a_parcel_made_while_writing_is_off_waits_and_is_not_lost(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account);
        config(['fulfillment.external_writes_enabled' => false]);

        $this->release($shipment);

        $this->assertSame(0, $this->bosta->callsTo('createDelivery'));
        $this->assertSame(DirectParcel::NONE, $this->factsOf($shipment)->state);
        config(['fulfillment.external_writes_enabled' => true]);
        $this->assertSame('submitted', $this->release($shipment->refresh())->status->value);
    }

    public function test_a_parcel_is_not_made_while_booking_is_shut(): void
    {
        $account = $this->prepared($this->bostaShipping(open: [DirectSwitch::Matching]));

        $this->assertRefused('direct_switch_is_off', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account));
        $this->assertSame(0, ProviderFulfillment::count());
    }

    public function test_the_connection_is_checked_by_a_question_that_makes_nothing(): void
    {
        foreach ([$this->bostaShipping(open: []), $this->bostaWarehouse(open: []), $this->flextock(open: [])] as $account) {
            $config = $this->configOf($account);
            $result = app(ProviderRegistry::class)->adapter($config->provider, $config->account())->testConnection();
            $this->assertTrue($result->ok, $account->provider . ': ' . $result->message);
            $this->assertNotNull($account->refresh()->checked_at);
        }
        $this->assertSame(['locations', 'listProducts'], array_column($this->bosta->calls, 'operation'));
        $this->assertSame(['signIn'], array_column($this->flextock->calls, 'operation'));
    }

    public function test_a_wrong_key_is_told_as_such(): void
    {
        $account = $this->bostaShipping(open: []);
        app(BostaAccounts::class)->save($account->id, secrets: [BostaAccounts::API_KEY => 'wrong']);
        $config = $this->configOf($account);

        $this->assertFalse(app(ProviderRegistry::class)->adapter($config->provider, $config->account())->testConnection()->ok);
        $this->assertSame('Unauthorized', $account->refresh()->last_error_message);
    }

    public function test_every_question_is_registered_with_what_it_does_and_every_ability_with_its_page(): void
    {
        foreach ([...BostaOperation::cases(), ...FlextockOperation::cases()] as $operation) {
            $this->assertContains($operation->value, ExternalOperations::registered());
        }
        foreach ([...BostaDocuments::abilities(), ...FlextockDocuments::abilities()] as $ability) {
            $this->assertMatchesRegularExpression('#^https://(docs\.bosta\.co|docs-fulfillment\.bosta\.co|help\.flextock\.com)/#', $ability->page);
            $this->assertSame('2027-01-01', $ability->readOn);
            $this->assertTrue($ability->state === DocumentedAbility::BUILT || $ability->note !== '', $ability->key);
        }
    }

    public function test_the_engine_finds_both_companies_by_their_entry_in_the_configuration(): void
    {
        $this->flextock();
        $this->bostaShipping();
        $manager = app(ProviderConnectionManager::class);

        $this->assertCount(1, $manager->accounts(FlextockAccounts::identity()));
        $this->assertCount(1, $manager->accounts(BostaAccounts::identity()));
    }
}
