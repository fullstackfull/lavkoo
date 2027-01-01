<?php

namespace Tests\Support\Payments;

use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\ContractFacts;
use App\Services\Payments\Panel\Data\NewMerchantAccount;

final class MerchantAccountsInMemory implements MerchantAccounts
{
    /** @var array<int, AccountCard> */
    public array $cards = [];

    /** @var array<int, array<string, string>> what a provider would be told, which no page may show */
    public array $secrets = [];

    /** @var list<int> */
    public array $checked = [];

    public function all(): array
    {
        return array_values($this->cards);
    }

    public function find(int $id): ?AccountCard
    {
        return $this->cards[$id] ?? null;
    }

    public function open(NewMerchantAccount $account): AccountCard
    {
        $id = count($this->cards) + 1;
        $this->secrets[$id] = array_filter($account->secrets());

        return $this->cards[$id] = new AccountCard(
            id: $id, gateway: $account->gateway, label: $account->label, companyId: $account->companyId, companyName: null, country: $account->country,
            environment: $account->environment, region: $account->region, keysHeld: array_keys($this->secrets[$id]),
        );
    }

    public function write(int $id, string $label, bool $isSharedOutside, array $secrets, int $adminId): AccountCard
    {
        $this->secrets[$id] = array_filter($secrets) + ($this->secrets[$id] ?? []);
        $old = $this->cards[$id];

        return $this->cards[$id] = new AccountCard(
            $old->id, $old->gateway, $label, $old->companyId, $old->companyName, $old->country, $old->environment, $old->region, $old->externalMerchant,
            array_keys($this->secrets[$id]), $old->isVerified, $old->isGoverned, $isSharedOutside, $old->notifyAt, $old->returnTo,
        );
    }

    public function writeContract(int $id, ContractFacts $contract): AccountCard
    {
        return $this->cards[$id] = new AccountCard(...[...get_object_vars($this->cards[$id]), 'contract' => $contract]);
    }

    public function standing(int $id): array
    {
        return [];
    }

    public function whyNotOpen(int $id, string $currency, array $methods): array
    {
        return [];
    }

    public function confirm(int $id, int $adminId): AccountCard
    {
        return $this->cards[$id];
    }

    public function check(int $id, int $adminId): ConnectionCheck
    {
        $this->checked[] = $id;

        return $id === 2
            ? new ConnectionCheck(asked: false, passed: true, words: 'only_the_shape_of_the_fields_was_looked_at')
            : new ConnectionCheck(asked: true, passed: true, words: 'the_provider_knows_this_account');
    }
}
