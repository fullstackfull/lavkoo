<?php

namespace App\Services\Payments\Panel\Engine;

use App\Enums\Payments\PaymentMethodKind;
use App\Exceptions\GatewayAccountRefusedException;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts as AccountsOfAssignments;
use App\Services\Payments\Engine\Accounts\StandingOfAccounts;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Engine\Routing\WhatAnAccountOpens;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\ContractFacts;
use App\Services\Payments\Panel\Data\NewMerchantAccount;
use App\Services\Payments\Panel\WordsOfPaying;
use DomainException;
use SensitiveParameter;

/** The merchant accounts of the engine, as cards without a key. */
final class AccountsOfTheEngine implements MerchantAccounts
{
    /** @var array<int, AccountCard>|null */
    private ?array $cards = null;

    public function __construct(
        private readonly AccountsOfAssignments $accounts,
        private readonly GatewayAccountSecrets $secrets,
        private readonly NotificationAddress $notifications,
        private readonly StandingOfAccounts $standings,
        private readonly WhatAnAccountOpens $accountOpens,
    ) {
    }

    public function all(): array
    {
        $this->cards ??= PaymentGatewayAccount::query()->with('legalEntity')->orderBy('id')->get()->keyBy('id')->map($this->card(...))->all();

        return array_values($this->cards);
    }

    public function find(int $id): ?AccountCard
    {
        $this->all();

        return $this->cards[$id] ?? null;
    }

    public function open(NewMerchantAccount $account): AccountCard
    {
        return $this->written(fn (): PaymentGatewayAccount => $this->accounts->add(
            gateway: $account->gateway,
            environment: $account->environment,
            country: $account->country,
            companyId: $account->companyId,
            externalMerchant: $account->externalMerchant,
            secrets: $account->secrets(),
            facts: ['label' => $account->label, 'region' => $account->region, 'is_shared_outside' => $account->isSharedOutside] + array_filter($account->contract->toFacts()),
        ));
    }

    public function write(int $id, string $label, bool $isSharedOutside, #[SensitiveParameter] array $secrets, int $adminId): AccountCard
    {
        return $this->written(function () use ($id, $label, $isSharedOutside, $secrets, $adminId): PaymentGatewayAccount {
            $account = PaymentGatewayAccount::query()->findOrFail($id);
            $this->accounts->refuseKeysOfAnotherMerchant(account: $account, secrets: $secrets);
            $account = $this->accounts->change(account: $account, facts: ['label' => $label, 'is_shared_outside' => $isSharedOutside]);

            return $this->accounts->renewKeys(account: $account, secrets: $secrets, by: $adminId);
        });
    }

    public function writeContract(int $id, ContractFacts $contract): AccountCard
    {
        return $this->written(fn (): PaymentGatewayAccount => $this->accounts->change(account: PaymentGatewayAccount::query()->findOrFail($id), facts: $contract->toFacts()));
    }

    public function standing(int $id): array
    {
        $account = PaymentGatewayAccount::query()->findOrFail($id);

        return $account->isGovernedByAssignments() ? $this->standings->of(account: $account) : [];
    }

    public function whyNotOpen(int $id, string $currency, array $methods): array
    {
        $account = PaymentGatewayAccount::query()->findOrFail($id);
        $open = array_map(static fn (string $method): ChosenWay => new ChosenWay(kind: PaymentMethodKind::from($method)), $methods);

        return $account->isGovernedByAssignments()
            ? array_map(WordsOfPaying::named(...), $this->accountOpens->whyNotOpen(account: $account, currency: $currency, open: $open))
            : [];
    }

    public function check(int $id, int $adminId): ConnectionCheck
    {
        $account = PaymentGatewayAccount::query()->findOrFail($id);
        $check = $account->isGovernedByAssignments() ? $this->accounts->check(account: $account) : null;
        if ($check === null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'this_gateway_cannot_be_asked_from_here');
        }
        if ($check->asked && $check->passed) {
            $this->written(fn (): PaymentGatewayAccount => $this->accounts->verify(account: $account, by: $adminId, check: $check));
        }

        return $check;
    }

    public function confirm(int $id, int $adminId): AccountCard
    {
        return $this->written(fn (): PaymentGatewayAccount => $this->accounts->verify(account: PaymentGatewayAccount::query()->findOrFail($id), by: $adminId));
    }

    /** @param callable(): PaymentGatewayAccount $write */
    private function written(callable $write): AccountCard
    {
        try {
            $account = $write();
        } catch (GatewayAccountRefusedException $refused) {
            throw $refused;
        } catch (DomainException $refused) {
            throw new GatewayAccountRefusedException(message: $refused->getMessage(), shown: WordsOfPaying::named($refused->getMessage()));
        } finally {
            $this->cards = null;
        }

        return $this->card(account: $account);
    }

    private function card(PaymentGatewayAccount $account): AccountCard
    {
        $company = $account->legalEntity;
        $isGoverned = $account->isGovernedByAssignments();

        return new AccountCard(
            id: (int) $account->id,
            gateway: (string) $account->gateway,
            label: trim((string) $account->label) ?: translate('merchant_account') . ' ' . $account->id,
            companyId: $account->legal_entity_id ?? ($isGoverned ? 0 : null),
            companyName: $company === null ? null : ($company->trade_name ?: $company->legal_name),
            country: $account->storefront_country,
            environment: (string) $account->environment,
            region: $account->region,
            externalMerchant: $account->external_merchant,
            keysHeld: $this->secrets->namesStored(account: $account),
            isVerified: $account->verified_at !== null,
            isGoverned: $isGoverned,
            isSharedOutside: (bool) $account->is_shared_outside,
            notifyAt: $isGoverned ? ($this->notifications->of(account: $account) ?: null) : null,
            contract: ContractFacts::of(account: $account),
        );
    }
}
