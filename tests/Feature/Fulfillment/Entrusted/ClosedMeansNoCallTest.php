<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\HowFarDocumented;
use App\Enums\Fulfillment\OperationMode;
use App\Models\CarrierAccount;
use App\Models\EntrustedParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\NotAllowed;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Providers\Bosta\BostaClient;
use App\Services\Fulfillment\Providers\Bosta\BostaOperation;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Providers\Flextock\FlextockClient;
use App\Services\Fulfillment\Providers\Flextock\FlextockOperation;
use App\Services\Fulfillment\Support\ExternalOperations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ClosedMeansNoCallTest extends EntrustedTestCase
{
    public function test_a_shop_without_an_account_asks_nobody_and_keeps_nothing(): void
    {
        DB::enableQueryLog();
        $this->artisan('fulfillment:poll')->assertSuccessful();
        $asked = collect(DB::getQueryLog())->pluck('query')->filter(static fn (string $query): bool => str_contains($query, 'entrusted_'));

        $this->assertSame([], $asked->values()->all());
        Http::assertNothingSent();
        $this->assertSame([], array_intersect(EntrustedCompanies::codes(), array_map(static fn ($identity): string => $identity->code(), app(ProviderRegistry::class)->identities())), 'neither is a source a product can be given');
    }

    public function test_opening_and_saving_an_account_asks_the_company_nothing_and_opens_nothing(): void
    {
        $account = CarrierAccountBook::of('bosta')->open(name: 'New', branch: 'EG', environment: CarrierEnvironment::Live);
        CarrierAccountBook::of('bosta')->save($account->id, enabled: true, secrets: ['shipping_key' => 'typed-key']);

        $companies = app(EntrustedCompanies::class);
        $config = $companies->account($account->id, EntrustedService::Shipping);
        foreach (CarrierOperation::cases() as $operation) {
            $this->assertFalse($companies->isOpen($config, $operation), $operation->value);
        }
        $this->assertTrue($config->bool('dry_run'));
        $this->assertFalse($config->bool('auto_dispatch'));
        $this->assertStringNotContainsString('typed-key', (string) DB::table('carrier_accounts')->value('credentials'));
        $this->assertArrayNotHasKey('credentials', CarrierAccount::first()->toArray());
        Http::assertNothingSent();
    }

    public function test_every_question_stays_here_while_its_operation_is_shut(): void
    {
        $accounts = [
            BostaClient::class => [$this->bostaShipping(open: []), BostaOperation::cases()],
            FlextockClient::class => [$this->flextock(open: []), FlextockOperation::cases()],
        ];
        foreach ($accounts as $client => [$account, $operations]) {
            foreach ($operations as $operation) {
                if (ExternalOperations::kindOf($operation->value, 'POST') === ExternalOperations::AUTH) {
                    continue;
                }
                try {
                    app($client)->ask($this->configOf($account), $operation, about: ['number' => '1']);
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
                if (ExternalOperations::kindOf($operation->value, $operation->method()) === ExternalOperations::WRITE) {
                    try {
                        $client->ask($this->configOf($account), $operation, about: ['number' => '1']);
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
        $this->assertSame(EntrustedParcel::NONE, $this->factsOf($shipment)->state);
        config(['fulfillment.external_writes_enabled' => true]);
        $this->assertSame('submitted', $this->release($shipment->refresh())->status->value);
    }

    public function test_a_parcel_is_not_made_while_booking_is_shut(): void
    {
        $account = $this->prepared($this->bostaShipping(open: [CarrierOperation::ReadPlaces]));

        $this->assertRefused('this_operation_is_closed_on_this_account', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account));
        $this->assertSame(0, ProviderFulfillment::count());
    }

    public function test_the_connection_is_checked_by_a_question_that_makes_nothing(): void
    {
        foreach ([$this->bostaShipping(open: [CarrierOperation::CheckAccount]), $this->bostaWarehouse(open: [CarrierOperation::CheckAccount]), $this->flextock(open: [CarrierOperation::CheckAccount])] as $account) {
            $config = $this->configOf($account);
            $result = app(ProviderRegistry::class)->adapter($config->provider, $config->account())->testConnection();
            $this->assertTrue($result->ok, $account->provider . ': ' . $result->message);
            $this->assertNotNull(CarrierAccount::find($account->id)->checked_at);
        }
        $this->assertSame(['locations', 'listProducts'], array_column($this->bosta->calls, 'operation'));
        $this->assertSame(['signIn'], array_column($this->flextock->calls, 'operation'));
    }

    public function test_a_wrong_key_is_told_as_such(): void
    {
        $account = $this->bostaShipping(open: [CarrierOperation::CheckAccount]);
        CarrierAccountBook::of('bosta')->save($account->id, secrets: ['shipping_key' => 'wrong']);
        $config = $this->configOf($account);

        $this->assertFalse(app(ProviderRegistry::class)->adapter($config->provider, $config->account())->testConnection()->ok);
        $this->assertSame('Unauthorized', CarrierAccount::find($account->id)->check_said);
    }

    public function test_every_question_is_registered_with_what_it_does_and_every_ability_with_its_page(): void
    {
        foreach ([...BostaOperation::cases(), ...FlextockOperation::cases()] as $operation) {
            $this->assertArrayHasKey($operation->value, config('fulfillment.providers.' . strtok($operation->value, '_') . '.operations'));
        }
        foreach (EntrustedCompanies::codes() as $code) {
            $describes = app(ProviderRegistry::class)->describe($code);
            $registered = config("fulfillment.providers.{$code}.operations");
            foreach ($describes->operations as $documented) {
                $this->assertSame([], array_diff($documented->calls, array_keys($registered)), $documented->operation->value);
                if ($documented->state === HowFarDocumented::Documented) {
                    $this->assertMatchesRegularExpression('#^https://(docs\.bosta\.co|docs-fulfillment\.bosta\.co|help\.flextock\.com)/#', $documented->evidence->source);
                    $this->assertSame('2027-01-01', $documented->evidence->readOn);
                } elseif ($documented->state === HowFarDocumented::WaitsForDocuments) {
                    $this->assertNotSame([], $documented->missing, $documented->operation->value);
                }
            }
            $named = array_merge(...array_map(static fn ($documented): array => $documented->calls, $describes->operations));
            $asked = array_keys(array_filter($registered, static fn (array $entry): bool => $entry[0] !== ExternalOperations::AUTH));
            $this->assertSame([], array_diff($asked, $named), 'a request no operation names would never leave');
        }
    }

    public function test_what_the_documents_leave_out_cannot_be_opened(): void
    {
        foreach ([[$this->bostaShipping(), CarrierOperation::ReadPrices], [$this->flextock(), CarrierOperation::ReceiveEvents], [$this->flextock('two'), CarrierOperation::ReadPlaces]] as [$account, $operation]) {
            try {
                app(WhatAnAccountMayDo::class)->setMode(new AccountOfACompany($account->provider, $account->id), $operation, OperationMode::ReadOnly, $account->service->value);
                $this->fail($operation->value . ' was opened');
            } catch (NotAllowed) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_engine_finds_both_companies_by_their_entry_in_the_configuration(): void
    {
        $this->flextock();
        $this->bostaShipping();
        $manager = app(ProviderConnectionManager::class);

        $this->assertCount(1, $manager->accounts(EntrustedCompanies::identity('flextock')));
        $this->assertCount(1, $manager->accounts(EntrustedCompanies::identity('bosta')));
    }
}
