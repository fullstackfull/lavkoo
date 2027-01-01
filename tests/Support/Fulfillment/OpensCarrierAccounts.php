<?php

namespace Tests\Support\Fulfillment;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\OperationMode;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;

/** The steps an owner takes before an account may carry anything, in one call, for tests that are about what comes after. */
trait OpensCarrierAccounts
{
    use ProvesCash;

    /** The tables of the accounts, after those of the fulfilment. */
    protected function carrierAccountTables(): void
    {
        foreach (glob(database_path('migrations/2027_09_10_*.php')) as $migration) {
            (require $migration)->up();
        }
    }

    /** An account with its keys, switched on. It has no role, no road and no operation yet. */
    protected function carrierAccount(string $provider, string $name, string $branch = 'EG', array $facts = [], array $secrets = []): AccountOfACompany
    {
        $book = CarrierAccountBook::of($provider);
        $account = $book->open(name: $name, branch: $branch, environment: CarrierEnvironment::Test, facts: $facts);
        $book->save(id: $account->id, enabled: true, secrets: $secrets);

        return new AccountOfACompany(provider: $provider, id: $account->id);
    }

    /** All three facts of a road, the role that goes with it, and the operation that books. */
    protected function opensRoad(AccountOfACompany $account, string $from, string $to, ?string $service = null, bool $cash = false, OperationMode $mode = OperationMode::ByItself): void
    {
        $may = app(WhatAnAccountMayDo::class);
        $may->writeRoad($account, $from, $to, ['terms_say' => true, 'is_proved' => true] + ($cash ? ['cash_terms_say' => true, 'cash_is_proved' => true] : []), $service);
        $may->chooseRoad($account, $from, $to, isOpen: true, service: $service);
        if ($cash) {
            $may->chooseCash($account, $from, $to, isOpen: true, service: $service);
            $this->provesCash($account->provider, $account->id, $service);
        }
        $may->giveRole($account, CarrierRole::ofDelivery($from, $to), isGiven: true, service: $service);
        $may->setMode($account, CarrierOperation::BookParcel, $mode, $service);
    }
}
