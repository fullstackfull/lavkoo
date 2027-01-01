<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Models\OtoAccount;
use App\Models\OtoAccountBinding;
use App\Models\ProviderApiLog;
use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Providers\Oto\OtoAbilities;
use App\Services\Fulfillment\Providers\Oto\OtoAccountCheck;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoAnswer;
use App\Services\Fulfillment\Providers\Oto\OtoClient;
use App\Services\Fulfillment\Providers\Oto\OtoEnvironment;
use App\Services\Fulfillment\Providers\Oto\OtoOperation;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Fulfillment\Providers\Oto\OtoTokens;
use App\Services\Fulfillment\Support\ExternalOperations;
use App\Services\Fulfillment\Support\ProviderAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Support\Fulfillment\OtoSimulator;

class OtoAccountsAndTokensTest extends OtoTestCase
{
    public function test_a_shop_without_an_account_knows_the_carrier_and_offers_it_nowhere(): void
    {
        $registry = app(ProviderRegistry::class);

        $this->assertSame('oto', $registry->identity('oto')?->code());
        $this->assertNotContains('oto', array_map(static fn ($carrier): string => $carrier->code(), $registry->identities()));
        $this->assertSame([], app(ProviderConnectionManager::class)->accounts(OtoAccounts::identity()));
        $this->assertFalse(app(ProviderConnectionManager::class)->config(OtoAccounts::identity())->enabled);
        $this->assertSame([], $this->oto->calls);
    }

    public function test_the_round_asks_a_shop_that_never_opened_an_account_nothing_more_and_follows_it_from_the_first_one(): void
    {
        $this->artisan('fulfillment:poll')->run();
        $asksAboutOto = function (): bool {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->artisan('fulfillment:poll')->run();

            return array_filter(DB::getQueryLog(), static fn (array $query): bool => str_contains($query['query'] . json_encode($query['bindings']), 'oto_')) !== [];
        };

        $this->assertFalse($asksAboutOto());
        $this->assertDatabaseMissing('business_settings', ['type' => OtoAccounts::OPENED]);

        app(OtoAccounts::class)->open(name: 'First', environment: OtoEnvironment::Test, country: 'SA');

        $this->assertTrue($asksAboutOto(), 'the settings held before the first account do not hide it');
    }

    public function test_a_new_account_is_shut_rehearses_and_has_every_switch_off(): void
    {
        $account = $this->accounts()->open(name: 'New', environment: OtoEnvironment::Test);
        $config = $this->accounts()->configOf($account);

        $this->assertFalse($config->enabled);
        $this->assertTrue($config->bool('dry_run'));
        $this->assertFalse($config->bool('auto_dispatch'));
        $this->assertFalse($config->bool('dispatch_enabled'));
        $this->assertSame(array_fill_keys(OtoSwitch::values(), false), $config->get('switches'));
    }

    public function test_a_shut_switch_lets_nothing_out_not_even_a_token(): void
    {
        $account = $this->otoAccount();

        foreach (OtoOperation::cases() as $operation) {
            if ($operation->switch() === null) {
                continue;
            }
            try {
                app(OtoClient::class)->ask($this->handle($account), $operation);
                $this->fail("{$operation->value} left with its switch off.");
            } catch (ProviderUnavailableException) {
            }
        }

        $this->assertSame([], $this->oto->calls);
    }

    public function test_each_operation_is_named_for_what_it_does_and_a_post_that_reads_is_a_read(): void
    {
        $writes = [OtoOperation::CreateOrder, OtoOperation::UpdateOrder, OtoOperation::CancelOrder, OtoOperation::CreateShipment, OtoOperation::CancelShipment, OtoOperation::CreateReturn,
            OtoOperation::ProductCreate, OtoOperation::BoxCreate, OtoOperation::StockSet, OtoOperation::InventoryOrderCreate, OtoOperation::PackingStatus];
        foreach (OtoOperation::cases() as $operation) {
            $this->assertSame(
                in_array($operation, $writes, true),
                ExternalOperations::isWrite($operation->value, $operation->method()),
                $operation->value,
            );
        }
    }

    public function test_reads_by_post_go_out_while_external_writes_are_off_and_writes_do_not(): void
    {
        config(['fulfillment.external_writes_enabled' => false]);
        $account = $this->otoAccount(open: [OtoSwitch::Matching, OtoSwitch::Ordering]);

        $this->assertTrue(app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA'])->ok());
        $this->assertSame(1, $this->oto->callsTo('getCities'));

        try {
            app(OtoClient::class)->ask($this->handle($account), OtoOperation::CreateOrder, ['orderId' => 'X']);
            $this->fail('A write left while external writes are off.');
        } catch (ProviderUnavailableException) {
        }
        $this->assertSame(0, $this->oto->callsTo('createOrder'));
    }

    public function test_with_external_writes_off_none_of_the_writes_leaves_whatever_switch_is_open(): void
    {
        config(['fulfillment.external_writes_enabled' => false]);
        $account = $this->handle($this->otoAccount(open: OtoSwitch::cases()));
        $writes = array_filter(OtoOperation::cases(), static fn (OtoOperation $operation): bool => ExternalOperations::isWrite(operation: $operation->value, method: $operation->method()));
        $this->assertCount(11, $writes);

        $refused = 0;
        foreach ($writes as $operation) {
            try {
                app(OtoClient::class)->ask($account, $operation, ['orderId' => 'X']);
            } catch (ProviderUnavailableException) {
                $refused++;
            }
        }

        $this->assertSame(11, $refused);
        $this->assertSame([], array_filter($this->oto->calls, static fn (array $call): bool => !str_contains(json_encode($call), 'refreshToken')));
    }

    public function test_one_token_serves_many_calls_and_is_renewed_when_it_lapses(): void
    {
        $account = $this->otoAccount(open: [OtoSwitch::Matching]);
        for ($turn = 0; $turn < 10; $turn++) {
            $this->assertTrue(app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA'])->ok());
        }
        $this->assertSame(1, $this->oto->callsTo('refreshToken'));

        Carbon::setTestNow(Carbon::now()->addMinutes(59));
        $this->assertTrue(app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA'])->ok());
        $this->assertSame(2, $this->oto->callsTo('refreshToken'));
    }

    public function test_a_token_refused_early_is_renewed_once_and_the_call_repeated_once(): void
    {
        $account = $this->otoAccount(open: [OtoSwitch::Matching]);
        app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA']);
        $this->oto->expireTokens();

        $this->assertTrue(app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA'])->ok());
        $this->assertSame(3, $this->oto->callsTo('getCities'));
        $this->assertSame(2, $this->oto->callsTo('refreshToken'));
    }

    public function test_whoever_waited_for_the_turn_uses_the_token_the_other_brought(): void
    {
        $account = $this->otoAccount();
        $stale = $this->accounts()->configOf($account);
        $first = app(OtoTokens::class)->for($stale);

        $this->assertSame($first, app(OtoTokens::class)->for($stale));
        $this->assertSame(1, $this->oto->callsTo('refreshToken'));
    }

    public function test_a_token_of_a_replaced_refresh_token_is_not_kept(): void
    {
        $account = $this->otoAccount();
        $this->accounts()->save(id: $account->id, secrets: [OtoAccounts::REFRESH_TOKEN => 'another-account']);

        $this->assertFalse($this->accounts()->keepToken(id: $account->id, issuedFrom: 'sim-refresh-one', issued: [OtoAccounts::ACCESS_TOKEN => 'of-the-old-one']));
        $this->assertNull($this->accounts()->account($account->id)->secret(OtoAccounts::ACCESS_TOKEN));
    }

    public function test_two_accounts_and_two_worlds_never_answer_for_each_other(): void
    {
        $first = $this->otoAccount(refreshToken: 'sim-a', open: [OtoSwitch::Reading]);
        $second = $this->otoAccount(refreshToken: 'sim-b', open: [OtoSwitch::Reading]);
        $live = $this->otoAccount(refreshToken: 'sim-a', open: [OtoSwitch::Reading], environment: OtoEnvironment::Live);

        foreach ([$first, $second, $live] as $account) {
            $this->assertTrue(app(OtoClient::class)->ask($this->handle($account), OtoOperation::Orders)->ok());
        }

        $asked = array_values(array_filter($this->oto->calls, static fn (array $call): bool => $call['operation'] === 'orders'));
        $this->assertSame([OtoSimulator::TEST . '|sim-a', OtoSimulator::TEST . '|sim-b', OtoSimulator::LIVE . '|sim-a'], array_column($asked, 'account'));
    }

    public function test_an_account_that_is_gone_is_said_and_no_other_takes_its_place(): void
    {
        $this->otoAccount();
        $this->expectException(ProviderAccountMissingException::class);

        app(ProviderConnectionManager::class)->forAccount(ProviderAccount::recorded(OtoAccounts::identity(), 999, 'SA'))->config(OtoAccounts::identity());
    }

    public function test_the_common_place_of_connections_does_not_write_an_account_of_oto(): void
    {
        $this->expectException(LogicException::class);

        app(ProviderConnectionManager::class)->save(OtoAccounts::identity(), enabled: true, baseUrl: null, settings: []);
    }

    public function test_no_secret_is_kept_open_logged_or_shown(): void
    {
        $account = $this->otoAccount(refreshToken: 'sim-very-secret-refresh', open: [OtoSwitch::Matching]);
        app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA']);
        $token = $this->accounts()->account($account->id)->secret(OtoAccounts::ACCESS_TOKEN);

        $this->assertNotNull($token);
        $everything = json_encode([
            DB::table('oto_accounts')->get(),
            ProviderApiLog::query()->get()->makeVisible([]),
            $account->refresh()->toArray(),
            print_r($this->accounts()->account($account->id), true),
        ]);
        $this->assertGreaterThan(0, ProviderApiLog::query()->where('provider', 'oto')->count());
        $this->assertStringNotContainsString('sim-very-secret-refresh', $everything);
        $this->assertStringNotContainsString($token, $everything);
    }

    public function test_what_the_plan_refuses_is_not_asked_again_until_the_account_is_checked(): void
    {
        $account = $this->otoAccount(open: [OtoSwitch::Pricing], plan: 'FreePackage');
        for ($turn = 0; $turn < 5; $turn++) {
            $this->assertSame(OtoAnswer::NEEDS_PLAN, app(OtoClient::class)->ask($this->handle($account), OtoOperation::FeesOfOwnContracts)->kind);
        }
        $this->assertSame(1, $this->oto->callsTo('checkDeliveryFee'));
        $this->assertSame(OtoAbilities::NEEDS_PLAN, $this->abilities($account)[OtoOperation::FeesOfOwnContracts->value]['state']);

        $this->oto->change(refreshToken: 'sim-refresh-one', facts: ['plan' => 'StarterPackage']);
        $this->assertTrue(app(OtoAccountCheck::class)->check($this->accounts()->account($account->id))->ok);
        $this->assertSame('StarterPackage', $account->refresh()->package_name);
        app(OtoClient::class)->ask($this->handle($account), OtoOperation::FeesOfOwnContracts);
        $this->assertSame(2, $this->oto->callsTo('checkDeliveryFee'));
    }

    public function test_the_abilities_say_what_was_seen_and_not_what_is_written(): void
    {
        $account = $this->otoAccount(open: [OtoSwitch::Matching]);
        $this->assertSame(OtoAbilities::NOT_TESTED, $this->abilities($account)[OtoOperation::Cities->value]['state']);

        app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA']);
        $matrix = $this->abilities($account);
        $this->assertSame(OtoAbilities::AVAILABLE, $matrix[OtoOperation::Cities->value]['state']);
        $this->assertSame(OtoAbilities::NOT_TESTED, $matrix[OtoOperation::CreateOrder->value]['state']);
        $this->assertSame(OtoAbilities::NOT_SUPPORTED, $matrix['buy_credit']['state']);

        $this->accounts()->save(id: $account->id, forget: [OtoAccounts::REFRESH_TOKEN]);
        $this->assertSame(OtoAbilities::NEEDS_SETUP, $this->abilities($account)[OtoOperation::Cities->value]['state']);
    }

    public function test_too_many_requests_rests_this_operation_and_no_other(): void
    {
        $account = $this->otoAccount(open: [OtoSwitch::Matching]);
        $this->oto->refuseOnce(endpoint: 'getCities', code: 'OTO1105', status: 200);

        $this->assertSame(OtoAnswer::SLOW_DOWN, app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA'])->kind);
        $this->assertSame(OtoAnswer::SLOW_DOWN, app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA'])->kind);
        $this->assertSame(1, $this->oto->callsTo('getCities'));
        $this->assertTrue(app(OtoClient::class)->ask($this->handle($account), OtoOperation::AvailableCities)->ok());

        $this->travel(2)->minutes();
        $this->assertTrue(app(OtoClient::class)->ask($this->handle($account), OtoOperation::Cities, ['country' => 'SA'])->ok());
    }

    public function test_an_answer_that_was_cut_is_unknown_and_a_refusal_under_200_is_a_refusal(): void
    {
        $account = $this->otoAccount(open: [OtoSwitch::Booking]);
        $this->oto->loseAnswerOf('createShipment');
        $this->assertSame(OtoAnswer::UNKNOWN, app(OtoClient::class)->ask($this->handle($account), OtoOperation::CreateShipment, ['orderId' => 'X'])->kind);

        $this->oto->refuseOnce(endpoint: 'createShipment', code: 'OTO1168', status: 200);
        $answer = app(OtoClient::class)->ask($this->handle($account), OtoOperation::CreateShipment, ['orderId' => 'X']);
        $this->assertSame([OtoAnswer::REFUSED, 'OTO1168'], [$answer->kind, $answer->code]);
    }

    public function test_checking_the_account_makes_nothing_at_oto(): void
    {
        $account = $this->otoAccount();
        $this->assertTrue(app(OtoAccountCheck::class)->check($this->accounts()->account($account->id))->ok);

        $this->assertSame(['health', 'refreshToken', 'accountInfo'], array_column($this->oto->calls, 'operation'));
    }

    public function test_an_account_is_chosen_by_what_it_is_kept_for_and_never_by_a_guess(): void
    {
        $wide = $this->otoAccount(refreshToken: 'sim-wide');
        $company = $this->otoAccount(refreshToken: 'sim-company');
        $this->accounts()->bind(id: $company->id, bindings: [OtoAccountBinding::COMPANY => [7], OtoAccountBinding::MARKET => ['SA', 'KW']]);

        $choose = fn (array $facts, OtoEnvironment $environment = OtoEnvironment::Test): ?int => $this->accounts()->chooseFor(facts: $facts, environment: $environment)?->id;
        $this->assertSame($company->id, $choose(['company' => 7, 'market' => 'SA']));
        $this->assertSame($wide->id, $choose(['company' => 8, 'market' => 'SA']));
        $this->assertSame($wide->id, $choose(['company' => 7, 'market' => 'AE']));
        $this->assertNull($choose(['company' => 7, 'market' => 'SA'], OtoEnvironment::Live));

        $this->otoAccount(refreshToken: 'sim-second-wide');
        $this->assertNull($choose(['company' => 8, 'market' => 'SA']));
    }

    public function test_the_tables_can_be_taken_back_and_laid_twice(): void
    {
        $migration = require database_path('migrations/2027_09_04_100000_create_the_accounts_of_oto.php');
        $migration->up();
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('oto_accounts'));
        $migration->up();
        $this->assertSame(0, OtoAccount::count());
    }

    /** @return array<string, array<string, mixed>> */
    private function abilities(OtoAccount $account): array
    {
        return app(OtoAbilities::class)->of($account->refresh(), $this->accounts()->configOf($account));
    }
}
