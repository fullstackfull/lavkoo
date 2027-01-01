<?php

namespace App\Services\Payments\Panel;

use App\Services\Payments\Panel\Contracts\MerchantAccounts;
use App\Services\Payments\Panel\Data\SettingChange;
use App\Services\Payments\Panel\Data\SettingsContent;

/**
 * What is different between two versions of the settings, whom it is felt by and which permission it takes: the one reading that the page of the difference,
 * the check of whoever saves and publishes, and the line of the audit are made from.
 */
final class SettingsDifference
{
    /** What ties an account, and with it a company and a bank, to a market. Changing any of the rest is a matter of order and of on and off. */
    private const TIES = [
        SettingsContent::ASSIGNMENTS => ['currency', 'company', 'channels', 'methods', 'countries', 'products', 'closed', 'min', 'max', 'from', 'until'],
        SettingsContent::WAYS => ['min', 'max', 'integration', 'hold_hours'],
    ];

    public function __construct(private readonly MerchantAccounts $accounts)
    {
    }

    /** @return list<SettingChange> */
    public function between(SettingsContent $before, SettingsContent $after): array
    {
        $changes = [];
        [$was, $is] = [$before->toArray(), $after->toArray()];

        foreach (SettingsContent::SECTIONS as $section) {
            $keys = array_map(strval(...), array_keys($was[$section] + $is[$section]));
            sort($keys, SORT_STRING);

            foreach ($keys as $key) {
                [$old, $new] = [$was[$section][$key] ?? null, $is[$section][$key] ?? null];
                $changes = [...$changes, ...match (true) {
                    $old === $new => [],
                    $old === null || $new === null => $this->rowCameOrWent(section: $section, key: $key, old: $old, new: $new, before: $before, after: $after),
                    default => $this->fieldsOf(section: $section, key: $key, old: $old, new: $new, before: $before, after: $after),
                }];
            }
        }

        return $changes;
    }

    /**
     * Brings a draft that was begun on an older version onto the one in force. What only one side changed is taken from that side; what both changed to
     * something different is answered as a conflict and stays as it is in force until a person says otherwise.
     *
     * @return array{content: SettingsContent, conflicts: list<array{section: string, key: string, field: ?string, theirs: mixed, mine: mixed}>}
     */
    public function bringOver(SettingsContent $base, SettingsContent $theirs, SettingsContent $mine): array
    {
        $merged = [];
        $conflicts = [];

        foreach (SettingsContent::SECTIONS as $section) {
            [$was, $inForce, $draft] = [$base->toArray()[$section], $theirs->toArray()[$section], $mine->toArray()[$section]];

            foreach (array_keys($was + $inForce + $draft) as $key) {
                [$b, $t, $m] = [$was[$key] ?? null, $inForce[$key] ?? null, $draft[$key] ?? null];

                if ($m === $b || $m === $t) {
                    $merged[$section][$key] = $t;
                } elseif ($t === $b) {
                    $merged[$section][$key] = $m;
                } elseif ($b === null || $t === null || $m === null) {
                    $merged[$section][$key] = $t;
                    $conflicts[] = ['section' => $section, 'key' => (string) $key, 'field' => null, 'theirs' => $t, 'mine' => $m];
                } else {
                    foreach ($t as $field => $value) {
                        $merged[$section][$key][$field] = $m[$field] === $b[$field] ? $value : ($value === $b[$field] || $value === $m[$field] ? $m[$field] : $value);
                        if ($m[$field] !== $b[$field] && $value !== $b[$field] && $value !== $m[$field]) {
                            $conflicts[] = ['section' => $section, 'key' => (string) $key, 'field' => $field, 'theirs' => $value, 'mine' => $m[$field]];
                        }
                    }
                }
            }
        }

        return ['content' => SettingsContent::fromArray($merged), 'conflicts' => $conflicts];
    }

    /** @return list<SettingChange> */
    private function rowCameOrWent(string $section, string $key, ?array $old, ?array $new, SettingsContent $before, SettingsContent $after): array
    {
        return [new SettingChange(
            kind: $old === null ? SettingChange::ADDED : SettingChange::REMOVED,
            section: $section,
            key: $key,
            field: null,
            from: $old,
            to: $new,
            gateway: $this->gatewayOf(section: $section, row: $old ?? $new, key: $key),
            markets: $this->marketsOf(section: $section, key: $key, row: $old ?? $new, before: $before, after: $after),
            permission: isset(self::TIES[$section]) ? PaymentPanelPermissionService::APPROVE_LINKS : PaymentPanelPermissionService::ORDER_AND_SWITCH,
        )];
    }

    /** @return list<SettingChange> */
    private function fieldsOf(string $section, string $key, array $old, array $new, SettingsContent $before, SettingsContent $after): array
    {
        $changes = [];
        foreach ($new as $field => $value) {
            if ($value !== $old[$field]) {
                $changes[] = new SettingChange(
                    kind: SettingChange::CHANGED,
                    section: $section,
                    key: $key,
                    field: $field,
                    from: $old[$field],
                    to: $value,
                    gateway: $this->gatewayOf(section: $section, row: $new, key: $key),
                    markets: $this->marketsOf(section: $section, key: $key, row: $new, before: $before, after: $after),
                    permission: in_array($field, self::TIES[$section] ?? [], true)
                        ? PaymentPanelPermissionService::APPROVE_LINKS
                        : PaymentPanelPermissionService::ORDER_AND_SWITCH,
                );
            }
        }

        return $changes;
    }

    private function gatewayOf(string $section, array $row, string $key): ?string
    {
        return match ($section) {
            SettingsContent::OFFERS => $row['gateway'],
            SettingsContent::ASSIGNMENTS, SettingsContent::WAYS => $this->accounts->find(id: $row['account'])?->gateway,
            SettingsContent::PLACES => null,
            default => $this->accounts->find(id: (int) $key)?->gateway,
        };
    }

    /**
     * Turning an account on or off is felt in every market it serves, before the change and after it. One that serves none yet is its own country's.
     *
     * @return list<string>|null
     */
    private function marketsOf(string $section, string $key, array $row, SettingsContent $before, SettingsContent $after): ?array
    {
        if ($section !== SettingsContent::ACCOUNTS) {
            return $row['market'] === SettingsContent::EVERY ? null : [$row['market']];
        }

        $served = array_values(array_unique([
            ...$before->marketsOf(account: (int) $key, alsoStopped: true),
            ...$after->marketsOf(account: (int) $key, alsoStopped: true),
        ]));

        $country = $this->accounts->find(id: (int) $key)?->country;

        return match (true) {
            $served !== [] => $served,
            $country !== null => [$country],
            default => null,
        };
    }
}
