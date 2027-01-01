<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Data\SettingChange;
use App\Services\Payments\Panel\Data\SettingsContent;

/**
 * Whether the signed-in employee may make the difference between two versions. It is asked when a draft is kept and again when it is published, because a
 * permission may have been taken away in between.
 */
final class SettingsGuard
{
    public function __construct(private readonly SettingsDifference $difference, private readonly AccountsInSight $accounts)
    {
    }

    /**
     * @return list<SettingChange> what is different
     * @throws SettingsNotAllowed
     */
    public function allow(SettingsContent $before, SettingsContent $after): array
    {
        $changes = $this->difference->between(before: $before, after: $after);
        $refused = array_values(array_filter($changes, fn (SettingChange $change): bool => !$this->allows(change: $change, before: $before)));

        if ($refused !== []) {
            throw new SettingsNotAllowed(changes: $refused);
        }

        return $changes;
    }

    private function allows(SettingChange $change, SettingsContent $before): bool
    {
        return PaymentPanelPermissionService::canIn(permission: $change->permission, markets: $change->markets) && $this->isOfAnAccountInSight(change: $change, before: $before);
    }

    /** Judged by the version before the change, or tying somebody else's account to one's own market would be what makes it one's own. */
    private function isOfAnAccountInSight(SettingChange $change, SettingsContent $before): bool
    {
        $account = match ($change->section) {
            SettingsContent::ACCOUNTS => (int) $change->key,
            SettingsContent::ASSIGNMENTS, SettingsContent::WAYS => (int) strtok($change->key, '|'),
            default => null,
        };

        return $account === null || $this->accounts->find(id: $account, content: $before) !== null;
    }
}
