<?php

namespace Tests\Support\Fulfillment;

use App\Models\CarrierDesk;
use App\Models\DirectParcel;
use App\Models\Order;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use App\Services\Fulfillment\OwnGoods\FrozenDecision;
use App\Services\Fulfillment\OwnGoods\ParcelPlan;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Mylerz\MylerzAccount;

/** Accounts of the carriers without a platform between, opened the way an owner opens them: role by role, operation by operation, road by road. */
trait OpensDirectAccounts
{
    /** @var array<string, int> the number of an account by the name a test gives it */
    private array $directAccounts = [];

    protected function directTables(): void
    {
        foreach (['2026_12_14_100000', '2026_12_23_100000', '2027_02_22_100100', '2027_09_05', '2027_09_10', '2027_09_13', '2027_09_14'] as $day) {
            foreach (glob(database_path("migrations/{$day}_*.php")) as $migration) {
                (require $migration)->up();
            }
        }
        CarrierParcelSchema::flush();
    }

    /**
     * The same number once more is the same account, opened anew as it is asked now.
     *
     * @param list<CarrierOperation|CarrierRole> $open
     * @param array<string, mixed> $settings
     * @param list<string> $roads
     * @param array<string, mixed> $facts of the account
     */
    protected function aramexAccount(array $open, array $settings = [], string $number = '20001', array $roads = ['EG:EG'], OperationMode $write = OperationMode::ByItself, array $facts = []): AramexAccount
    {
        $account = $this->directAccount(AramexAccount::CODE, $number, $settings + AramexSimulator::settings($number), AramexSimulator::SECRETS, $facts);
        $this->opens($account, $open, $roads, $write);

        return AramexAccount::numbered($account->id);
    }

    /** @param list<CarrierOperation|CarrierRole> $open @param array<string, mixed> $settings @param list<string> $roads @param array<string, mixed> $facts */
    protected function mylerzAccount(array $open, array $settings = [], array $roads = ['EG:EG'], array $facts = [], string $name = 'by hand'): MylerzAccount
    {
        $account = $this->directAccount(MylerzAccount::CODE, $name, $settings + [
            'pickup_places' => [['code' => 'MAIN', 'is_used' => true, 'country' => 'EG']], 'cod_supported' => true, 'cod_verified' => true,
        ], [], $facts);
        $this->opens($account, $open, $roads, OperationMode::Simulated);

        return MylerzAccount::numbered($account->id);
    }

    /** @param array<int, int> $units by order line */
    protected function directParcel(Order $order, ProviderConfig $account, array $units = [], string $placeCode = 'MAIN', mixed ...$box): DirectParcel
    {
        $shipment = app(ParcelsOfOwnGoods::class)->make(new ParcelPlan(
            order: $order, account: $account, decision: new FrozenDecision(role: CarrierRole::DeliveryInside->value, ruleReference: 'by_hand'), units: $units, leavesFrom: $placeCode, box: new BoxOfAParcel(...$box),
        ));

        return DirectParcel::where('provider_fulfillment_id', $shipment->id)->firstOrFail();
    }

    /** @return list<CarrierOperation|CarrierRole> */
    protected static function everythingOfAramex(): array
    {
        return [
            CarrierOperation::CheckAccount, CarrierOperation::ReadPlaces, CarrierOperation::ReadPrices, CarrierOperation::BookParcel, CarrierOperation::ReadLabel, CarrierOperation::AskPickup,
            CarrierOperation::CancelPickup, CarrierOperation::Track, CarrierOperation::BookReturn, CarrierRole::CashAtTheDoor, CarrierRole::ReadingStatements,
        ];
    }

    private function directAccount(string $provider, string $name, array $settings, array $secrets, array $facts): AccountOfACompany
    {
        $book = CarrierAccountBook::of($provider);
        $this->directAccounts[$provider . $name] ??= $book->open(name: $name, branch: 'EG', environment: CarrierEnvironment::Test)->id;
        $book->save(id: $this->directAccounts[$provider . $name], enabled: true, facts: $facts, settings: $settings, secrets: $secrets);

        // What every company's account has to have on for the shared book of parcels.
        app(CarrierDesks::class)->save($provider, (string) $this->directAccounts[$provider . $name], array_fill_keys(CarrierDesk::SWITCHES_OF_RUNNING, true) + ['money_currency' => 'EGP'], by: 1);

        return new AccountOfACompany(provider: $provider, id: $this->directAccounts[$provider . $name]);
    }

    /** @param list<CarrierOperation|CarrierRole> $open @param list<string> $roads */
    private function opens(AccountOfACompany $account, array $open, array $roads, OperationMode $write): void
    {
        $may = app(WhatAnAccountMayDo::class);
        foreach (self::everythingOfAramex() as $one) {
            $one instanceof CarrierOperation && $may->setMode($account, $one, OperationMode::Closed);
        }
        $roles = [];
        foreach ($open as $one) {
            if ($one instanceof CarrierRole) {
                $roles[] = $one;
                continue;
            }
            $may->setMode($account, $one, $one->isWrite() ? $write : OperationMode::ReadOnly);
            $roles[] = match ($one) {
                CarrierOperation::BookParcel => CarrierRole::DeliveryInside,
                CarrierOperation::BookReturn => CarrierRole::Returning,
                CarrierOperation::AskPickup => CarrierRole::Pickup,
                CarrierOperation::Track => CarrierRole::Tracking,
                default => null,
            };
        }
        foreach (CarrierRole::cases() as $role) {
            $isGiven = in_array($role, $roles, true);
            if ($isGiven) {
                $may->proveRole($account, $role, isProved: true, proof: 'contract of the simulator', on: '2027-01-01');
            }
            $may->giveRole($account, $role, isGiven: $isGiven);
        }
        $cash = in_array(CarrierRole::CashAtTheDoor, $open, true);
        foreach ($roads as $road) {
            [$from, $to] = explode(':', $road);
            $may->writeRoad($account, $from, $to, ['terms_say' => true, 'is_proved' => true, 'cash_terms_say' => true, 'cash_is_proved' => true]);
            $may->chooseRoad($account, $from, $to, isOpen: true);
            $may->chooseCash($account, $from, $to, isOpen: $cash);
        }
    }
}
