<?php

namespace App\Services\Odoo\Expenses;

use App\Models\Admin;
use App\Models\ShopExpense;
use App\Models\ShopExpenseMoment;
use App\Services\AuditLogger;

/** Writes down what happened to an expense: in its own history, and in the trail of the panel where a person did it. */
final readonly class ExpenseHistory
{
    public const BY_A_PERSON = 'person';
    public const BY_ODOO = 'odoo';
    public const BY_THE_SHOP = 'shop';

    public function __construct(private AuditLogger $audit)
    {
    }

    /** @param array<string, scalar|null> $facts */
    public function tell(ShopExpense $expense, string $what, ?Admin $admin = null, array $facts = [], string $by = self::BY_THE_SHOP): void
    {
        ShopExpenseMoment::query()->create([
            'expense_id' => $expense->id,
            'what' => $what,
            'by_whom' => $admin === null ? $by : self::BY_A_PERSON,
            'admin_id' => $admin?->id,
            'facts' => $facts === [] ? null : $facts,
        ]);
        if ($admin !== null) {
            $this->audit->record(
                action: 'expense.' . $what,
                subject: ['type' => 'shop_expense', 'id' => $expense->id],
                context: $facts + ['version' => $expense->version],
                country: $expense->country,
                actor: ['type' => 'admin', 'id' => $admin->id, 'name' => $admin->name],
            );
        }
    }
}
