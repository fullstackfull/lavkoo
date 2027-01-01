<?php

namespace App\Services\Odoo\Expenses;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Enums\Expenses\ExpenseAbility;

/**
 * What of the expenses is switched on in this shop, and which roles may do what. Everything is off until somebody saves it, and with ENTRY off there is no page, no
 * link, no draft of a contract, no row of Odoo and no answer to the phone: the shop is as it was.
 */
final readonly class ExpenseSettings
{
    public const SETTING = 'shop_expenses';

    public const ENTRY = 'entry';
    public const CONTRACTS = 'contracts';
    public const TO_ODOO = 'to_odoo';
    public const FROM_ODOO = 'from_odoo';
    public const PHONE = 'phone';
    public const PROFIT = 'profit';

    public const SWITCHES = [self::ENTRY, self::CONTRACTS, self::TO_ODOO, self::FROM_ODOO, self::PHONE, self::PROFIT];

    public function __construct(private BusinessSettingRepositoryInterface $settings)
    {
    }

    public function isOn(string $switch): bool
    {
        $switches = (array) ($this->stored()['switches'] ?? []);

        return (bool) ($switches[self::ENTRY] ?? false) && (bool) ($switches[$switch] ?? false);
    }

    /** @return list<int>|null the roles named for an ability; null while nobody named any */
    public function rolesOf(ExpenseAbility $ability): ?array
    {
        $roles = $this->stored()['roles'][$ability->value] ?? null;

        return is_array($roles) && $roles !== [] ? array_map(intval(...), array_values($roles)) : null;
    }

    /**
     * @param array<string, bool> $switches
     * @param array<string, list<int>> $roles by ability
     */
    public function save(array $switches, array $roles): void
    {
        $this->settings->updateOrInsert(type: self::SETTING, value: [
            'switches' => array_map(boolval(...), array_intersect_key($switches, array_flip(self::SWITCHES))),
            'roles' => array_filter(array_map(
                static fn (array $ids): array => array_values(array_unique(array_filter(array_map(intval(...), $ids)))),
                array_intersect_key($roles, array_flip(array_column(ExpenseAbility::cases(), 'value'))),
            )),
        ]);
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        return webConfigList(name: self::SETTING);
    }
}
