<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\AccountCard;
use App\Services\Payments\Panel\Data\SettingsContent;

/** Which merchant accounts the signed-in employee is shown, and in which markets a change of one is felt. */
final class AccountsInSight
{
    public function __construct(private readonly MerchantAccounts $accounts)
    {
    }

    /** @return array<int, AccountCard> by id */
    public function all(SettingsContent $content): array
    {
        $seen = [];
        foreach ($this->accounts->all() as $account) {
            if ($this->isSeen(account: $account, content: $content)) {
                $seen[$account->id] = $account;
            }
        }

        return $seen;
    }

    public function find(int $id, SettingsContent $content): ?AccountCard
    {
        $account = $this->accounts->find(id: $id);

        return $account !== null && $this->isSeen(account: $account, content: $content) ? $account : null;
    }

    /** One is seen by whoever works in a market it serves or in the country it was opened for. */
    public function isSeen(AccountCard $account, SettingsContent $content): bool
    {
        $held = PaymentPanelPermissionService::marketsHeld();

        return $held === null || array_intersect($this->feltIn(account: $account, content: $content), $held) !== [];
    }

    /** @return list<string> every market it serves or served, and its own country while it serves none */
    public function feltIn(AccountCard $account, SettingsContent $content): array
    {
        $served = $content->marketsOf(account: $account->id, alsoStopped: true);

        return $served === [] ? array_values(array_filter([$account->country])) : $served;
    }

    /** Its keys are shared by every market it serves, so all of them are asked about, and one that belongs nowhere is for whoever answers for all. */
    public function mayWriteTheKeysOf(AccountCard $account, SettingsContent $content): bool
    {
        return PaymentPanelPermissionService::canIn(permission: PaymentPanelPermissionService::CHANGE_KEYS, markets: $this->feltIn(account: $account, content: $content) ?: null);
    }
}
