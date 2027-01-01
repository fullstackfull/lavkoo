<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Contracts\PaymentSettings;
use App\Services\Payments\Panel\Data\PublishedSettings;
use App\Services\Payments\Panel\Data\SettingChange;

/** What each version changed, of which an employee kept to some markets is told what is felt in theirs. */
final class SettingsHistory
{
    public function __construct(private readonly PaymentSettings $settings, private readonly SettingsDifference $difference)
    {
    }

    /** @return list<PublishedSettings> the newest first */
    public function versions(): array
    {
        return $this->settings->history();
    }

    public function version(int $version): ?PublishedSettings
    {
        return $version < 1 ? null : $this->settings->version(version: $version);
    }

    /** @return list<SettingChange> */
    public function changesOfVersion(PublishedSettings $version): array
    {
        $before = $this->settings->version(version: $version->version - 1)?->content;
        if ($before === null || $version->content === null) {
            return [];
        }

        return $this->inSight(changes: $this->difference->between(before: $before, after: $version->content));
    }

    /** @return list<array{version: PublishedSettings, changes: list<SettingChange>}> the last versions that touched this gateway */
    public function changesOf(string $gateway, int $versions): array
    {
        $touched = [];
        foreach ($this->settings->history(most: $versions) as $published) {
            $version = $this->version(version: $published->version);
            $changes = $version === null ? [] : array_values(array_filter($this->changesOfVersion(version: $version), static fn (SettingChange $change): bool => $change->gateway === $gateway));
            if ($changes !== []) {
                $touched[] = ['version' => $published, 'changes' => $changes];
            }
        }

        return $touched;
    }

    /**
     * @param list<SettingChange> $changes
     * @return list<SettingChange>
     */
    private function inSight(array $changes): array
    {
        $held = PaymentPanelPermissionService::marketsHeld();

        return $held === null ? $changes : array_values(array_filter($changes, static fn (SettingChange $change): bool => $change->markets === null || array_intersect($change->markets, $held) !== []));
    }
}
